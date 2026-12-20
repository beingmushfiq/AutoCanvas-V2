<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Http\Controllers;

use App\Modules\Advertising\Application\AdvertisingAudit;
use App\Modules\Advertising\Application\AdvertisingCapabilityGuard;
use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Application\FinancialGuardrailsService;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingAccountCapability;
use App\Modules\Advertising\Domain\AdvertisingAuditLog;
use App\Modules\Advertising\Domain\FxRate;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AdvertisingController extends Controller
{
    public function __construct(
        private readonly AdvertisingProviderRegistry $providers,
        private readonly AdvertisingCapabilityGuard $guard,
        private readonly FinancialGuardrailsService $guardrails,
    ) {}

    public function providers(Workspace $workspace): JsonResponse
    {
        return response()->json(['data' => $this->providers->descriptors()]);
    }

    public function accounts(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingAccount::query()
            ->where('workspace_id', $workspace->id)
            ->orderBy('provider')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingAccount $a): array => $a->toApi())->values()]);
    }

    public function connect(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array{provider: string, brand_id?: string|null} $data */
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'brand_id' => ['nullable', 'uuid'],
        ]);

        if (! empty($data['brand_id'])) {
            $exists = Brand::query()->where('workspace_id', $workspace->id)->where('id', $data['brand_id'])->exists();
            if (! $exists) {
                throw new ApiException('not_found', 'Brand not found in this workspace.', 404);
            }
        }

        $this->guard->ensureKillSwitchAllows('connect');
        $this->guard->ensureCanConnectAccount($workspace);

        $descriptor = $this->providers->descriptor($data['provider']);
        $adapter = $this->providers->adapter($data['provider']);

        if (! (bool) $descriptor['configured'] || $adapter === null || ! $adapter->isConfigured()) {
            /** @var list<string> $required */
            $required = is_array($descriptor['required_env'] ?? null) ? $descriptor['required_env'] : [];
            throw new ApiException(
                'advertising.not_configured',
                "{$descriptor['name']} credentials are not configured on this environment. AutoCanvas never simulates advertiser connections.",
                503,
                ['provider' => $data['provider'], 'status' => $descriptor['status'], 'required_env' => $required],
            );
        }

        if ($descriptor['status'] === 'awaiting_approval') {
            throw new ApiException(
                'advertising.awaiting_approval',
                "{$descriptor['name']} API production approval is pending.",
                503,
                ['provider' => $data['provider'], 'status' => 'awaiting_approval'],
            );
        }

        $state = Str::random(40);
        $url = $adapter->buildAuthorizationUrl($workspace, $state);

        /** @var User|null $actor */
        $actor = $request->user();
        AdvertisingAudit::record($workspace, $actor, 'advertising.oauth_initiated', 'AdvertisingProvider', $data['provider'], ['brand_id' => $data['brand_id'] ?? null]);

        return response()->json(['data' => ['url' => $url, 'provider' => $data['provider']]]);
    }

    public function showAccount(Workspace $workspace, string $accountId): JsonResponse
    {
        $account = $this->findAccount($workspace, $accountId);

        return response()->json(['data' => $account->toApi()]);
    }

    public function disconnectAccount(Request $request, Workspace $workspace, string $accountId): Response
    {
        $this->guard->ensureKillSwitchAllows('disconnect');
        $account = $this->findAccount($workspace, $accountId);
        $account->status = 'disconnected';
        $account->save();

        /** @var User|null $actor */
        $actor = $request->user();
        AdvertisingAudit::record($workspace, $actor, 'advertising.account_disconnected', 'AdvertisingAccount', $account->id, ['provider' => $account->provider]);

        return response()->noContent();
    }

    public function capabilities(Workspace $workspace, string $accountId): JsonResponse
    {
        $account = $this->findAccount($workspace, $accountId);
        $caps = AdvertisingAccountCapability::query()
            ->where('workspace_id', $workspace->id)
            ->where('account_id', $account->id)
            ->orderBy('api_product')
            ->orderBy('resource_type')
            ->orderBy('operation')
            ->get();

        return response()->json(['data' => $caps->map(fn (AdvertisingAccountCapability $c): array => $c->toApi())->values()]);
    }

    public function guardrails(Workspace $workspace): JsonResponse
    {
        $policies = $this->guardrails->list($workspace);
        if ($policies === []) {
            return response()->json(['data' => [$this->guardrails->resolveEffective($workspace, ['workspace' => $workspace->id])->toApi()]]);
        }

        return response()->json(['data' => array_map(fn ($p): array => $p->toApi(), $policies)]);
    }

    public function upsertGuardrail(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'scope' => ['required', 'string', Rule::in(FinancialGuardrailsService::SCOPES)],
            'scope_id' => ['required', 'string', 'max:80'],
            'currency' => ['required', 'string', 'size:3'],
            'max_daily_spend_minor' => ['nullable', 'integer', 'min:0'],
            'max_lifetime_spend_minor' => ['nullable', 'integer', 'min:0'],
            'max_monthly_spend_minor' => ['nullable', 'integer', 'min:0'],
            'max_budget_increase_pct' => ['nullable', 'integer', 'min:0', 'max:500'],
            'warning_threshold_pct' => ['nullable', 'integer', 'min:1', 'max:100'],
            'auto_pause_enabled' => ['nullable', 'boolean'],
            'autonomy_level' => ['required', 'integer', 'min:1', 'max:4'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $policy = $this->guardrails->upsert($workspace, $actor, $data);

        return response()->json(['data' => $policy->toApi()]);
    }

    public function auditLogs(Workspace $workspace): JsonResponse
    {
        $logs = AdvertisingAuditLog::query()
            ->with('actor:id,name')
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $logs->map(fn (AdvertisingAuditLog $l): array => $l->toApi())->values()]);
    }

    public function fxRates(Workspace $workspace): JsonResponse
    {
        $rates = FxRate::query()
            ->orderByDesc('as_of_at')
            ->orderBy('base_currency')
            ->orderBy('quote_currency')
            ->limit(100)
            ->get();

        return response()->json(['data' => $rates->map(fn (FxRate $r): array => $r->toApi())->values()]);
    }

    private function findAccount(Workspace $workspace, string $accountId): AdvertisingAccount
    {
        $account = AdvertisingAccount::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $accountId)
            ->first();

        if ($account === null) {
            throw new ApiException('not_found', 'Advertiser account not found.', 404);
        }

        return $account;
    }
}
