<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Shared\Http\Errors\ApiException;

/**
 * The server-side check every external action must pass, immediately before acting
 * (INTEGRATIONS.md §5). A stale or unknown capability is treated as unavailable.
 */
final class CapabilityGuard
{
    public function __construct(private readonly ConnectorRegistry $registry) {}

    public function ensure(SocialAccount $account, string $capabilityKey): void
    {
        $account->loadMissing(['connection', 'capabilities']);
        $capability = $account->capabilities->firstWhere('capability_key', $capabilityKey);

        $reason = match (true) {
            $account->status !== 'active' => 'This account is no longer connected.',
            $account->connection->status !== SocialConnection::ACTIVE => 'Reconnect this account to continue.',
            // Added to the network after this account was connected: its permissions were never checked.
            $capability === null && in_array($capabilityKey, ($this->registry->available()[$account->provider_key] ?? null)?->capabilityKeys() ?? [], true) => 'Reconnect this account to give AutoCanvas this permission.',
            $capability === null => 'This network does not support this action.',
            $capability->expires_at !== null && $capability->expires_at->isPast() => 'Account permissions need re-checking.',
            $capability->status !== 'available' => $capability->reason ?? 'This action is not available for this account.',
            default => null,
        };

        if ($reason !== null) {
            throw new ApiException('capability.unavailable', $reason, 409, [
                'capability' => $capabilityKey,
                'status' => $capability === null ? 'unavailable' : $capability->status,
            ]);
        }
    }
}
