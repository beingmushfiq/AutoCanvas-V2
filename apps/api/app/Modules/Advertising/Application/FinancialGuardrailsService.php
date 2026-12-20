<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Domain\AdvertisingBudgetPolicy;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Enforces hierarchical financial guardrails (campaign -> account -> brand -> workspace -> organization)
 * and AI autonomy policies.
 *
 * Non-negotiable invariant:
 * - Default autonomy level is ALWAYS 1 (Recommendations only).
 * - AI-initiated budget increases and spending-limit removals are HARD-BLOCKED at ALL levels (1-4).
 */
final class FinancialGuardrailsService
{
    /** @var list<string> Most-specific to least-specific resolution order. */
    public const SCOPES = ['campaign', 'account', 'brand', 'workspace', 'organization'];

    /** @return list<AdvertisingBudgetPolicy> */
    public function list(Workspace $workspace): array
    {
        /** @var list<AdvertisingBudgetPolicy> $policies */
        $policies = AdvertisingBudgetPolicy::query()
            ->where('workspace_id', $workspace->id)
            ->orderBy('scope')
            ->orderBy('scope_id')
            ->get()
            ->all();

        return $policies;
    }

    /** @param array<string, mixed> $input */
    public function upsert(Workspace $workspace, User $actor, array $input): AdvertisingBudgetPolicy
    {
        $scope = (string) $input['scope'];
        $scopeId = (string) $input['scope_id'];
        $currency = strtoupper((string) $input['currency']);
        $autonomyLevel = (int) ($input['autonomy_level'] ?? 1);

        $policy = AdvertisingBudgetPolicy::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->id,
                'scope' => $scope,
                'scope_id' => $scopeId,
            ],
            [
                'currency' => $currency,
                'max_daily_spend_minor' => isset($input['max_daily_spend_minor']) ? (int) $input['max_daily_spend_minor'] : null,
                'max_lifetime_spend_minor' => isset($input['max_lifetime_spend_minor']) ? (int) $input['max_lifetime_spend_minor'] : null,
                'max_monthly_spend_minor' => isset($input['max_monthly_spend_minor']) ? (int) $input['max_monthly_spend_minor'] : null,
                'max_budget_increase_pct' => (int) ($input['max_budget_increase_pct'] ?? 0),
                'warning_threshold_pct' => (int) ($input['warning_threshold_pct'] ?? 80),
                'auto_pause_enabled' => (bool) ($input['auto_pause_enabled'] ?? false),
                'autonomy_level' => max(1, min(4, $autonomyLevel)),
                'updated_by' => $actor->id,
            ],
        );

        AdvertisingAudit::record(
            $workspace,
            $actor,
            'advertising.guardrail_updated',
            'AdvertisingBudgetPolicy',
            $policy->id,
            [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'currency' => $currency,
                'autonomy_level' => $policy->autonomy_level,
            ],
        );

        return $policy;
    }

    /**
     * Resolve the most specific policy matching the given scope map.
     * Falls back to an unsaved strict Level 1 default when none exists.
     *
     * @param  array<string, string>  $scopeIds
     */
    public function resolveEffective(Workspace $workspace, array $scopeIds, string $currency = 'USD'): AdvertisingBudgetPolicy
    {
        foreach (self::SCOPES as $scope) {
            $id = $scopeIds[$scope] ?? null;
            if ($id === null || $id === '') {
                continue;
            }
            $policy = AdvertisingBudgetPolicy::query()
                ->where('workspace_id', $workspace->id)
                ->where('scope', $scope)
                ->where('scope_id', $id)
                ->first();
            if ($policy !== null) {
                return $policy;
            }
        }

        return new AdvertisingBudgetPolicy([
            'workspace_id' => $workspace->id,
            'scope' => 'workspace',
            'scope_id' => $workspace->id,
            'currency' => strtoupper($currency),
            'max_daily_spend_minor' => null,
            'max_lifetime_spend_minor' => null,
            'max_monthly_spend_minor' => null,
            'max_budget_increase_pct' => 0,
            'warning_threshold_pct' => 80,
            'auto_pause_enabled' => false,
            'autonomy_level' => 1,
        ]);
    }

    /**
     * Validate a proposed budget change against hierarchical guardrails and AI safety rules.
     *
     * @param  array<string, string>  $scopeIds
     */
    public function assertBudgetChangeAllowed(
        Workspace $workspace,
        array $scopeIds,
        string $currency,
        int $previousAmountMinor,
        int $newAmountMinor,
        string $period = 'daily',
        bool $isAiInitiated = false,
    ): void {
        $policy = $this->resolveEffective($workspace, $scopeIds, $currency);

        if ($isAiInitiated && $newAmountMinor > $previousAmountMinor) {
            throw new ApiException(
                'advertising.ai_budget_increase_forbidden',
                'AI agents are strictly forbidden from increasing advertising expenditure at all autonomy levels (1-4) without explicit human approval.',
                403,
                ['autonomy_level' => $policy->autonomy_level],
            );
        }

        if (strtoupper($currency) !== strtoupper($policy->currency)) {
            throw new ApiException(
                'advertising.currency_mismatch',
                "Currency mismatch: account uses {$currency} while guardrail policy uses {$policy->currency}.",
                422,
                ['account_currency' => strtoupper($currency), 'policy_currency' => strtoupper($policy->currency)],
            );
        }

        $cap = match ($period) {
            'lifetime' => $policy->max_lifetime_spend_minor,
            'monthly' => $policy->max_monthly_spend_minor,
            default => $policy->max_daily_spend_minor,
        };

        if ($cap !== null && $newAmountMinor > $cap) {
            throw new ApiException(
                'advertising.guardrail_exceeded',
                "Proposed {$period} budget exceeds configured cap of {$cap} minor units ({$policy->currency}).",
                422,
                ['period' => $period, 'cap_minor' => $cap, 'proposed_minor' => $newAmountMinor],
            );
        }

        if ($previousAmountMinor > 0 && $newAmountMinor > $previousAmountMinor && $policy->max_budget_increase_pct > 0) {
            $maxAllowed = (int) floor($previousAmountMinor * (100 + $policy->max_budget_increase_pct) / 100);
            if ($newAmountMinor > $maxAllowed) {
                throw new ApiException(
                    'advertising.guardrail_exceeded',
                    "Budget increase exceeds maximum authorized {$policy->max_budget_increase_pct}% limit.",
                    422,
                    ['max_allowed_minor' => $maxAllowed, 'proposed_minor' => $newAmountMinor],
                );
            }
        }
    }

    /** Hard-block AI removal of any financial limit across all autonomy levels (1-4). */
    public function assertCanRemoveLimit(bool $isAiInitiated): void
    {
        if ($isAiInitiated) {
            throw new ApiException(
                'advertising.ai_limit_removal_forbidden',
                'AI agents cannot remove or weaken financial safeguards at any autonomy level.',
                403,
            );
        }
    }
}
