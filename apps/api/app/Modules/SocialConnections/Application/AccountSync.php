<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;

/** Re-discovers a connection's accounts and records each account's capabilities. */
final class AccountSync
{
    public function sync(SocialConnection $connection, ProviderConnector $connector, string $accessToken, ?string $brandIdForNew = null): void
    {
        $now = now();
        $ttl = $now->copy()->addHours((int) config('connectors.capability_ttl_hours'));
        $seen = [];

        foreach ($connector->discoverAccounts($accessToken) as $discovered) {
            $account = SocialAccount::query()->firstOrNew([
                'connection_id' => $connection->id,
                'provider_account_id' => $discovered->id,
            ]);
            if (! $account->exists) {
                $account->forceFill(['workspace_id' => $connection->workspace_id, 'provider_key' => $connection->provider_key, 'brand_id' => $brandIdForNew]);
            }
            $account->forceFill([
                'account_type' => $discovered->type,
                'display_name' => $discovered->displayName,
                'username' => $discovered->username,
                'avatar_url' => $discovered->avatarUrl,
                'status' => 'active',
            ])->save();
            $seen[] = $account->id;

            foreach ($connector->inspectCapabilities($accessToken, $discovered, $connection->scopes) as $result) {
                AccountCapability::query()->updateOrCreate(
                    ['social_account_id' => $account->id, 'capability_key' => $result->key],
                    ['status' => $result->status, 'reason' => $result->reason, 'required_scopes' => $result->requiredScopes, 'checked_at' => $now, 'expires_at' => $ttl],
                );
            }
        }

        // Accounts the provider no longer returns can't be acted on.
        SocialAccount::query()->where('connection_id', $connection->id)->whereNotIn('id', $seen)->update(['status' => 'disconnected']);
        $connection->forceFill(['last_validated_at' => $now, 'last_error' => null])->save();
    }
}
