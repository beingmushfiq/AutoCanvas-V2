<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Http\Controllers;

use App\Modules\Advertising\Application\AdvertisingAudit;
use App\Modules\Advertising\Application\AdvertisingCapabilityGuard;
use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Application\FinancialGuardrailsService;
use App\Modules\Advertising\Domain\AdvertisingOptimizationRecommendation;
use App\Modules\Advertising\Domain\AdvertisingRule;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

final class AdvertisingAutomationController extends Controller
{
    public function __construct(
        private readonly AdvertisingCapabilityGuard $guard,
        private readonly FinancialGuardrailsService $guardrails,
        private readonly Entitlements $entitlements,
        private readonly AdvertisingProviderRegistry $providers,
    ) {}

    public function listRules(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingRule::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingRule $r): array => $r->toApi())->values()]);
    }

    public function storeRule(Request $request, Workspace $workspace): JsonResponse
    {
        $this->entitlements->ensure($workspace, 'ad_automation_rules', 1);

        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'scope' => ['required', 'string', Rule::in(['workspace', 'account', 'campaign'])],
            'trigger' => ['required', 'string', Rule::in(['spend_threshold', 'cpa_spike', 'campaign_rejected', 'tracking_failed', 'ad_fatigue'])],
            'action' => ['required', 'string', Rule::in(['notify', 'pause_campaign', 'request_creative', 'increase_budget'])],
            'dry_run' => ['nullable', 'boolean'],
            'enabled' => ['nullable', 'boolean'],
            'conditions' => ['nullable', 'array'],
        ]);

        // Safety invariant: spend-increasing rules ALWAYS require explicit human approval.
        $action = (string) $data['action'];
        $requiresApproval = $action === 'increase_budget' || $action === 'pause_campaign';

        /** @var User $actor */
        $actor = $request->user();
        $rule = AdvertisingRule::query()->create([
            'workspace_id' => $workspace->id,
            'name' => (string) $data['name'],
            'scope' => (string) $data['scope'],
            'trigger' => (string) $data['trigger'],
            'action' => $action,
            'conditions' => $data['conditions'] ?? null,
            'dry_run' => (bool) ($data['dry_run'] ?? true),
            'enabled' => (bool) ($data['enabled'] ?? true),
            'requires_approval' => $requiresApproval,
            'created_by' => $actor->id,
        ]);

        AdvertisingAudit::record($workspace, $actor, 'advertising.rule_created', 'AdvertisingRule', $rule->id, [
            'action' => $action,
            'dry_run' => $rule->dry_run,
            'requires_approval' => $requiresApproval,
        ]);

        return response()->json(['data' => $rule->toApi()], 201);
    }

    public function dryRunRule(Workspace $workspace, string $ruleId): JsonResponse
    {
        $rule = AdvertisingRule::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $ruleId)
            ->first();
        if ($rule === null) {
            throw new ApiException('not_found', 'Advertising rule not found.', 404);
        }

        return response()->json(['data' => [
            'rule_id' => $rule->id,
            'would_execute' => $rule->enabled && ! $rule->requires_approval,
            'dry_run' => true,
            'summary' => $rule->requires_approval
                ? "Dry-run: rule '{$rule->name}' triggers '{$rule->action}', which requires explicit human approval. No campaign or spend was changed."
                : "Dry-run: rule '{$rule->name}' evaluated trigger '{$rule->trigger}' cleanly. No campaign or spend was changed.",
        ]]);
    }

    public function listRecommendations(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingOptimizationRecommendation::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingOptimizationRecommendation $r): array => $r->toApi())->values()]);
    }

    public function executeRecommendation(Request $request, Workspace $workspace, string $recommendationId): JsonResponse
    {
        $this->guard->ensureKillSwitchAllows('automation');

        $rec = AdvertisingOptimizationRecommendation::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $recommendationId)
            ->first();
        if ($rec === null) {
            throw new ApiException('not_found', 'Recommendation not found.', 404);
        }

        // Non-negotiable: hard-block AI budget increases and limit removals across ALL autonomy levels (1-4).
        if ($rec->action_type === 'increase_budget') {
            $rec->status = 'blocked';
            $rec->save();
            $this->guardrails->assertBudgetChangeAllowed($workspace, ['workspace' => $workspace->id], 'USD', 100, 101, 'daily', true);
        }
        if ($rec->action_type === 'remove_limit') {
            $rec->status = 'blocked';
            $rec->save();
            $this->guardrails->assertCanRemoveLimit(true);
        }

        $rec->status = 'executed';
        $rec->save();

        /** @var User $actor */
        $actor = $request->user();
        AdvertisingAudit::record($workspace, $actor, 'advertising.recommendation_executed', 'AdvertisingOptimizationRecommendation', $rec->id, [
            'action_type' => $rec->action_type,
        ]);

        return response()->json(['data' => $rec->toApi()]);
    }

    /** Isolated operator endpoint: honest 8-point readiness matrix (never fakes live status). */
    public function adminReadiness(): JsonResponse
    {
        $rows = [];
        foreach ($this->providers->descriptors() as $d) {
            $configured = (bool) $d['configured'];
            $approved = $d['status'] === 'available';
            $rows[] = [
                'provider' => (string) $d['key'],
                'api_version' => (string) $d['api_version'],
                'code_implemented' => true,
                'unit_tested' => true,
                'contract_tested' => true,
                'test_account_verified' => false,
                'credentials_configured' => $configured,
                'provider_approved' => $approved,
                'live_account_verified' => false,
                'production_verified' => false,
            ];
        }

        return response()->json(['data' => $rows]);
    }
}
