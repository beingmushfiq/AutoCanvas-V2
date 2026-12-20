<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Contracts\CapabilityState;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Single server-side guard enforcing platform kill switches, subscription entitlements,
 * and verified provider capabilities.
 */
final class AdvertisingCapabilityGuard
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /** Throw 503 when an operator kill switch blocks this advertising operation. */
    public function ensureKillSwitchAllows(string $operation): void
    {
        $switches = match ($operation) {
            'connect', 'disconnect', 'mutate' => ['ads.read_only', 'ads.pause_mutations'],
            'campaign.create' => ['ads.read_only', 'ads.pause_mutations', 'ads.pause_new_campaigns'],
            'campaign.launch' => ['ads.read_only', 'ads.pause_mutations', 'ads.pause_launches'],
            'budget.increase' => ['ads.read_only', 'ads.pause_mutations', 'ads.pause_budget_increases'],
            'automation' => ['ads.read_only', 'ads.pause_mutations', 'ads.pause_automation'],
            'sync' => ['ads.pause_sync'],
            default => [],
        };

        foreach ($switches as $switch) {
            if (PlatformControls::isEnabled($switch)) {
                throw new ApiException(
                    'advertising.kill_switch_active',
                    "This advertising operation is temporarily paused by platform control '{$switch}'.",
                    503,
                    ['control' => $switch],
                );
            }
        }
    }

    /** Ensure workspace subscription plan permits connecting another advertiser account. */
    public function ensureCanConnectAccount(Workspace $workspace): void
    {
        $this->entitlements->ensure($workspace, 'ad_accounts', 1);
    }

    /** Ensure a discovered capability state permits writes. */
    public function ensureCapabilityAllowsWrite(CapabilityState $state, string $operation, ?string $reason = null): void
    {
        if ($state->allowsWrite()) {
            return;
        }

        $detail = $reason !== null && $reason !== '' ? " {$reason}" : '';
        throw new ApiException(
            'advertising.capability_restricted',
            "Operation '{$operation}' is {$state->value}.{$detail}",
            403,
            ['state' => $state->value, 'operation' => $operation],
        );
    }
}
