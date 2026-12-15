<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\Billing\Application\Entitlements;
use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Domain\Workspace;

/** Re-discovers a connection's accounts and records each account's capabilities. */
final class AccountSync
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function sync(SocialConnection $connection, ProviderConnector $connector, string $accessToken, ?string $brandIdForNew = null): void
    {
        $now = now();
        $ttl = $now->copy()->addHours((int) config('connectors.capability_ttl_hours'));
        $seen = [];
        $workspace = Workspace::query()->findOrFail($connection->workspace_id);

        foreach ($connector->discoverAccounts($accessToken) as $discovered) {
            $account = SocialAccount::query()->firstOrNew([
                'connection_id' => $connection->id,
                'provider_account_id' => $discovered->id,
            ]);
            if (! $account->exists) {
                $account->forceFill(['workspace_id' => $connection->workspace_id, 'provider_key' => $connection->provider_key, 'brand_id' => $brandIdForNew]);
            }
            // An account beyond the plan's limit is kept but can't be used until there's room (never dropped silently).
            $status = 'active';
            if ($account->status !== 'active') {
                $limit = $this->entitlements->limit($workspace, 'social_accounts');
                $status = is_int($limit) && $this->entitlements->used($workspace, 'social_accounts') >= $limit ? 'over_limit' : 'active';
            }
            $account->forceFill([
                'account_type' => $discovered->type,
                'display_name' => $discovered->displayName,
                'username' => $discovered->username,
                'avatar_url' => $discovered->avatarUrl,
                'status' => $status,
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
