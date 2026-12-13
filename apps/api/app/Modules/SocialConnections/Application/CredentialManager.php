<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\TokenSet;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\OAuthCredential;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\SocialConnections\Notifications\ConnectionNeedsReauthorization;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Stores, refreshes and destroys provider credentials. Tokens are decrypted only in memory, right
 * before use, and never passed through queue payloads (ARCHITECTURE.md §7).
 */
final class CredentialManager
{
    public function __construct(
        private readonly SecretVault $vault,
        private readonly ConnectorRegistry $registry,
        private readonly AuditLog $audit,
    ) {}

    public function store(SocialConnection $connection, TokenSet $tokens): void
    {
        OAuthCredential::query()->updateOrCreate(['connection_id' => $connection->id], [
            'encrypted_access_token' => $this->vault->encrypt($tokens->accessToken),
            'encrypted_refresh_token' => $tokens->refreshToken !== null ? $this->vault->encrypt($tokens->refreshToken) : null,
            'key_version' => $this->vault->keyVersion(),
            'token_expires_at' => $tokens->expiresAt,
            'refreshed_at' => now(),
        ]);
        $connection->forceFill(['token_expires_at' => $tokens->expiresAt, 'scopes' => $tokens->scopes])->save();
    }

    /**
     * A usable access token, refreshing first when it expires soon. Concurrent callers share one
     * refresh through a lock, so a rotating refresh token is never used twice.
     */
    public function accessToken(SocialConnection $connection): string
    {
        if ($connection->status !== SocialConnection::ACTIVE) {
            throw new ApiException('connection.needs_reauthorization', 'Reconnect this account to continue.', 409);
        }
        if ($this->expiresSoon($connection)) {
            Cache::lock("oauth-refresh:{$connection->id}", 30)->block(10, function () use ($connection): void {
                $connection->refresh();
                if ($this->expiresSoon($connection)) {
                    $this->refreshNow($connection);
                }
            });
            $connection->refresh();
            if ($connection->status !== SocialConnection::ACTIVE) {
                throw new ApiException('connection.needs_reauthorization', 'Reconnect this account to continue.', 409);
            }
        }

        $credential = $connection->credential()->firstOrFail();

        return $this->vault->decrypt($credential->encrypted_access_token);
    }

    public function markNeedsReauthorization(SocialConnection $connection, string $error): void
    {
        DB::transaction(function () use ($connection, $error): void {
            $connection->forceFill(['status' => SocialConnection::NEEDS_REAUTH, 'last_error' => $error])->save();
            // Nothing can be trusted until the user reconnects.
            AccountCapability::query()->whereIn('social_account_id', $connection->accounts()->select('id'))
                ->update(['status' => 'unknown', 'reason' => 'Reconnect this account to restore access.']);
        });
        $workspace = Workspace::query()->find($connection->workspace_id);
        $this->audit->record('connection.needs_reauthorization', $workspace, $connection, ['provider' => $connection->provider_key, 'error' => $error]);
        $connector = $connection->connected_by ? User::query()->find($connection->connected_by) : null;
        $connector?->notify(new ConnectionNeedsReauthorization($connection->workspace_id, $connection->id, $connection->display_name, $workspace === null ? '' : $workspace->name));
    }

    /** Revokes at the provider (best effort) and deletes everything secret. */
    public function destroy(SocialConnection $connection): void
    {
        $credential = $connection->credential()->first();
        if ($credential) {
            try {
                $this->registry->get($connection->provider_key)->revoke($this->vault->decrypt($credential->encrypted_access_token));
            } catch (\Throwable) {
                // Local disconnection must succeed even if the provider can't be reached.
            }
        }
        DB::transaction(function () use ($connection): void {
            OAuthCredential::query()->where('connection_id', $connection->id)->delete();
            $ids = SocialAccount::query()->where('connection_id', $connection->id)->pluck('id');
            AccountCapability::query()->whereIn('social_account_id', $ids)->delete();
            SocialAccount::query()->whereIn('id', $ids)->update(['status' => 'disconnected']);
            $connection->forceFill(['status' => SocialConnection::REVOKED, 'token_expires_at' => null])->save();
        });
    }

    private function refreshNow(SocialConnection $connection): void
    {
        $credential = $connection->credential()->first();
        $refresh = $credential?->encrypted_refresh_token;
        if ($refresh === null) {
            $this->markNeedsReauthorization($connection, 'no_refresh_token');

            return;
        }
        try {
            $this->store($connection, $this->registry->get($connection->provider_key)->refresh($this->vault->decrypt($refresh)));
        } catch (ConnectorException $e) {
            if ($e->needsReauthorization) {
                $this->markNeedsReauthorization($connection, $e->errorCode);

                return;
            }
            throw $e;
        }
    }

    private function expiresSoon(SocialConnection $connection): bool
    {
        return $connection->token_expires_at !== null
            && $connection->token_expires_at->lte(now()->addMinutes((int) config('connectors.refresh_ahead_minutes')));
    }
}
