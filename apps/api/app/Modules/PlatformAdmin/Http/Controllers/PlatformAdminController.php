<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Http\Controllers;

use App\Modules\Billing\Application\Entitlements;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Billing\Gateways\GatewayManager;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use App\Modules\PlatformAdmin\Application\PlatformAudit;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Modules\PlatformAdmin\Domain\PlatformAuditLog;
use App\Modules\PlatformAdmin\Domain\SupportAccessGrant;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Health\ReadinessCheck;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Isolated Platform Operator Master Control Panel API (/api/v1/admin/*).
 * Metadata-only visibility: never exposes customer OAuth tokens, API keys, passwords, messages or payloads.
 */
final class PlatformAdminController
{
    public function __construct(
        private readonly PlatformControls $controls,
        private readonly ReadinessCheck $readiness,
        private readonly GatewayManager $gateways,
        private readonly Entitlements $entitlements,
    ) {}

    public function health(QueueFactory $queue): JsonResponse
    {
        $results = $this->readiness->run();
        $ok = ! in_array(false, $results, true);
        $key = (string) config('monitoring.scheduler_heartbeat_key');
        $lastRun = Cache::get($key);
        $lastRunAt = is_int($lastRun) ? $lastRun : (is_numeric($lastRun) ? (int) $lastRun : null);
        $staleAfter = (int) config('monitoring.scheduler_stale_after_seconds');
        $stale = $lastRunAt === null || (Carbon::now()->getTimestamp() - $lastRunAt) > $staleAfter;

        $pending = null;
        try {
            $pending = $queue->connection()->size();
        } catch (Throwable) {
            $pending = null;
        }
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        return new JsonResponse(['data' => [
            'env' => (string) config('app.env'),
            'status' => $ok && ! $stale ? 'ok' : 'degraded',
            'checks' => array_map(fn (bool $pass): string => $pass ? 'ok' : 'unavailable', $results),
            'queue' => ['connection' => (string) config('queue.default'), 'pending' => $pending],
            'scheduler' => [
                'last_run_at' => $lastRunAt === null ? null : Carbon::createFromTimestamp($lastRunAt)->toIso8601String(),
                'stale' => $stale,
            ],
            'failed_jobs' => $failedJobs,
            'counts' => [
                'workspaces' => Workspace::query()->count(),
                'users' => User::query()->count(),
                'active_subscriptions' => Subscription::query()->whereIn('status', Subscription::LIVE)->count(),
                'active_support_grants' => SupportAccessGrant::query()->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
            ],
        ]]);
    }

    public function controls(): JsonResponse
    {
        return new JsonResponse(['data' => $this->controls->list()]);
    }

    public function updateControl(Request $request, string $controlKey): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $data = $request->validate([
            'value' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        return new JsonResponse(['data' => $this->controls->set($controlKey, (bool) $data['value'], (string) $data['reason'], $operator)]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $workspaces = Workspace::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($q, '%_').'%'))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $wsIds = $workspaces->pluck('id')->all();
        $subs = Subscription::query()->whereIn('workspace_id', $wsIds)->get()->keyBy('workspace_id');
        $members = WorkspaceMembership::query()->whereIn('workspace_id', $wsIds)->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');
        $brands = Brand::query()->whereIn('workspace_id', $wsIds)->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');
        $accounts = SocialAccount::query()->whereIn('workspace_id', $wsIds)->selectRaw('workspace_id, count(*) as c')->groupBy('workspace_id')->pluck('c', 'workspace_id');
        $grants = SupportAccessGrant::query()->whereIn('workspace_id', $wsIds)->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('expires_at')->get()->keyBy('workspace_id');

        $rows = $workspaces->map(function (Workspace $ws) use ($subs, $members, $brands, $accounts, $grants): array {
            /** @var Subscription|null $sub */
            $sub = $subs->get($ws->id);
            /** @var SupportAccessGrant|null $grant */
            $grant = $grants->get($ws->id);

            return [
                'id' => $ws->id,
                'name' => $ws->name,
                'type' => $ws->type->value,
                'plan_key' => $this->entitlements->planKey($ws),
                'subscription_status' => $sub?->status,
                'subscription_currency' => $sub?->currency,
                'member_count' => (int) ($members[$ws->id] ?? 0),
                'brand_count' => (int) ($brands[$ws->id] ?? 0),
                'social_account_count' => (int) ($accounts[$ws->id] ?? 0),
                'active_support_grant' => $grant === null ? null : [
                    'id' => $grant->id,
                    'reason' => $grant->reason,
                    'scope' => $grant->scope,
                    'expires_at' => $grant->expires_at->toIso8601String(),
                ],
                'created_at' => $ws->created_at?->toIso8601String() ?? '',
            ];
        })->values()->all();

        return new JsonResponse(['data' => $rows]);
    }

    public function grantSupportAccess(Request $request, string $workspace): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();
        $ws = Workspace::query()->find($workspace) ?? throw new ApiException('not_found', 'Workspace not found.', 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'scope' => ['sometimes', Rule::in(['diagnostics', 'billing_status'])],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:480'],
        ]);

        $grant = SupportAccessGrant::query()->create([
            'workspace_id' => $ws->id,
            'operator_id' => $operator->id,
            'reason' => trim((string) $data['reason']),
            'scope' => (string) ($data['scope'] ?? 'diagnostics'),
            'expires_at' => now()->addMinutes((int) $data['duration_minutes']),
        ]);

        PlatformAudit::record($operator, 'support_access.granted', 'Workspace', $ws->id, $grant->reason, [
            'grant_id' => $grant->id, 'scope' => $grant->scope, 'duration_minutes' => (int) $data['duration_minutes'],
        ]);

        return new JsonResponse(['data' => [
            'id' => $grant->id,
            'workspace_id' => $grant->workspace_id,
            'operator_id' => $grant->operator_id,
            'reason' => $grant->reason,
            'scope' => $grant->scope,
            'expires_at' => $grant->expires_at->toIso8601String(),
            'revoked_at' => null,
        ]], 201);
    }

    public function revokeSupportAccess(Request $request, string $grantId): Response
    {
        /** @var User $operator */
        $operator = $request->user();
        $grant = SupportAccessGrant::query()->find($grantId) ?? throw new ApiException('not_found', 'Grant not found.', 404);
        if ($grant->revoked_at === null) {
            $grant->forceFill(['revoked_at' => now()])->save();
            PlatformAudit::record($operator, 'support_access.revoked', 'SupportAccessGrant', $grant->id, 'Revoked by operator');
        }

        return new Response(null, 204);
    }

    public function providers(): JsonResponse
    {
        $rows = [];
        foreach ($this->gateways->available() as $gw) {
            $rows[] = [
                'group' => 'billing',
                'key' => $gw['key'],
                'label' => $gw['label'],
                'status' => $gw['simulated'] ? 'simulated' : ($gw['enabled'] ? 'configured' : 'awaiting_credentials'),
                'detail' => $gw['reason'],
            ];
        }

        $rows[] = [
            'group' => 'messaging',
            'key' => 'whatsapp',
            'label' => 'WhatsApp Cloud API',
            'status' => config('whatsapp.provider') === 'simulated' ? 'simulated' : 'configured',
            'detail' => config('whatsapp.provider') === 'simulated' ? 'Running simulated webhook provider.' : null,
        ];
        $rows[] = [
            'group' => 'local_presence',
            'key' => 'gbp',
            'label' => 'Google Business Profile',
            'status' => 'policy_gated',
            'detail' => 'Policy gate: '.(string) config('gbp.policy_gate', 'unresolved').' (fixture-only until cleared).',
        ];

        // Honest Track 3 Advertising suite statuses — never simulated.
        foreach (['meta' => 'Meta Ads (v27.0)', 'google_ads' => 'Google Ads (v26.x)', 'tiktok_ads' => 'TikTok Ads (Smart+)', 'linkedin_ads' => 'LinkedIn Ads (202611)'] as $key => $label) {
            $rows[] = [
                'group' => 'advertising',
                'key' => $key,
                'label' => $label,
                'status' => 'awaiting_implementation',
                'detail' => 'Scheduled for Track 3 (Advertising Management Suite). Zero simulated data.',
            ];
        }

        return new JsonResponse(['data' => $rows]);
    }

    public function auditLogs(): JsonResponse
    {
        $logs = PlatformAuditLog::query()->with('operator')->orderByDesc('occurred_at')->limit(100)->get();

        return new JsonResponse(['data' => $logs->map(fn (PlatformAuditLog $l): array => [
            'id' => $l->id,
            'operator_name' => $l->operator?->name,
            'action' => $l->action,
            'target_type' => $l->target_type,
            'target_id' => $l->target_id,
            'reason' => $l->reason,
            'request_id' => $l->request_id,
            'occurred_at' => $l->occurred_at->toIso8601String(),
        ])->all()]);
    }
}
