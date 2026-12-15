<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Shared\Http\Errors\ApiException;
use Closure;

/**
 * Runs one pull for an account's stream: re-checks the capability, gets a fresh token, and
 * records the checkpoint, or the failure with backoff (30 min doubling, capped at a day).
 */
final class AccountStreamSync
{
    public function __construct(
        private readonly ConnectorRegistry $registry,
        private readonly CredentialManager $credentials,
        private readonly CapabilityGuard $capabilities,
    ) {}

    public function state(SocialAccount $account, string $stream): ProviderSyncState
    {
        return ProviderSyncState::query()->firstOrCreate(
            ['social_account_id' => $account->id, 'stream' => $stream],
            ['workspace_id' => $account->workspace_id, 'next_sync_at' => now()],
        );
    }

    /**
     * @param  list<string>  $capabilities  checked before calling; all must be available
     * @param  Closure(ProviderConnector, string, array<string, mixed>|null): array<string, mixed>  $pull  returns the new cursor
     */
    public function run(SocialAccount $account, string $stream, array $capabilities, int $intervalMinutes, Closure $pull): ProviderSyncState
    {
        $state = $this->state($account, $stream);
        $state->forceFill(['last_attempt_at' => now()]);
        try {
            if ($account->status !== 'active') {
                throw new ApiException('account.disconnected', 'This account is no longer connected.', 409);
            }
            foreach ($capabilities as $capability) {
                $this->capabilities->ensure($account, $capability);
            }
            $cursor = $pull($this->registry->get($account->provider_key), $this->credentials->accessToken($account->connection), $state->cursor);
            $state->forceFill([
                'cursor' => $cursor, 'last_success_at' => now(), 'failures' => 0, 'last_error' => null,
                'next_sync_at' => now()->addMinutes($intervalMinutes),
            ])->save();
        } catch (ApiException|ConnectorException $e) {
            $failures = $state->failures + 1;
            $state->forceFill([
                'failures' => $failures, 'last_error' => mb_substr($e->getMessage(), 0, 300),
                'next_sync_at' => now()->addMinutes(min(24 * 60, 30 * 2 ** ($failures - 1))),
            ])->save();
        }

        return $state;
    }
}
