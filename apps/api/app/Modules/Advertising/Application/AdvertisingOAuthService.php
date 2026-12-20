<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingAccountCapability;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Handles official OAuth initiation and callbacks using single-use cache-backed
 * state and PKCE S256 code_verifier (10-minute TTL).
 */
final class AdvertisingOAuthService
{
    public const STATE_TTL_SECONDS = 600;

    public function __construct(
        private readonly AdvertisingProviderRegistry $providers,
        private readonly AdvertisingCapabilityGuard $guard,
    ) {}

    /** @return array{url: string, provider: string} */
    public function initiate(Workspace $workspace, User $actor, string $provider, ?string $brandId = null): array
    {
        $descriptor = $this->providers->descriptor($provider);
        $adapter = $this->providers->adapter($provider);

        if (! (bool) $descriptor['configured'] || $adapter === null || ! $adapter->isConfigured()) {
            /** @var list<string> $required */
            $required = is_array($descriptor['required_env'] ?? null) ? $descriptor['required_env'] : [];
            throw new ApiException(
                'advertising.not_configured',
                "{$descriptor['name']} credentials are not configured on this environment. AutoCanvas never simulates advertiser connections.",
                503,
                ['provider' => $provider, 'status' => $descriptor['status'], 'required_env' => $required],
            );
        }

        if ($descriptor['status'] === 'awaiting_approval') {
            throw new ApiException(
                'advertising.awaiting_approval',
                "{$descriptor['name']} API production approval is pending.",
                503,
                ['provider' => $provider, 'status' => 'awaiting_approval'],
            );
        }

        $state = Str::random(48);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        Cache::put($this->stateKey($state), [
            'workspace_id' => $workspace->id,
            'actor_id' => $actor->id,
            'provider' => $provider,
            'brand_id' => $brandId,
            'code_verifier' => $codeVerifier,
        ], self::STATE_TTL_SECONDS);

        $url = $adapter->buildAuthorizationUrl($workspace, $state, $codeChallenge);

        AdvertisingAudit::record($workspace, $actor, 'advertising.oauth_initiated', 'AdvertisingProvider', $provider, ['brand_id' => $brandId]);

        return ['url' => $url, 'provider' => $provider];
    }

    /**
     * Validate single-use state + PKCE verifier, exchange code, discover real accounts and capabilities.
     *
     * @return array{workspace_id: string, provider: string, accounts_connected: int}
     */
    public function handleCallback(string $provider, string $state, string $code): array
    {
        /** @var mixed $payload */
        $payload = Cache::pull($this->stateKey($state));
        if (! is_array($payload) || ($payload['provider'] ?? null) !== $provider) {
            throw new ApiException('advertising.invalid_oauth_state', 'OAuth state is invalid, expired, or already used.', 400);
        }

        $workspace = Workspace::query()->find((string) ($payload['workspace_id'] ?? ''));
        if ($workspace === null) {
            throw new ApiException('not_found', 'Workspace not found.', 404);
        }

        $actor = User::query()->find((string) ($payload['actor_id'] ?? ''));
        $brandId = isset($payload['brand_id']) && is_string($payload['brand_id']) ? $payload['brand_id'] : null;
        $codeVerifier = isset($payload['code_verifier']) && is_string($payload['code_verifier']) ? $payload['code_verifier'] : null;

        $adapter = $this->providers->adapter($provider);
        if ($adapter === null || ! $adapter->isConfigured()) {
            throw new ApiException('advertising.not_configured', 'Provider adapter is not configured.', 503);
        }

        $tokens = $adapter->exchangeCode($code, $codeVerifier);

        $connection = AdvertisingConnection::query()->create([
            'workspace_id' => $workspace->id,
            'provider' => $provider,
            'external_user_id' => $tokens['external_user_id'],
            'label' => ucfirst($provider).' connection',
            'access_token_encrypted' => $tokens['access_token'],
            'refresh_token_encrypted' => $tokens['refresh_token'],
            'scopes' => $tokens['scopes'],
            'token_expires_at' => $tokens['expires_in'] !== null ? now()->addSeconds($tokens['expires_in']) : null,
            'status' => 'active',
            'connected_by' => $actor?->id,
        ]);

        $discovered = $adapter->discoverAccounts($tokens['access_token']);
        $connected = 0;

        foreach ($discovered as $acct) {
            $existing = AdvertisingAccount::query()
                ->where('workspace_id', $workspace->id)
                ->where('provider', $provider)
                ->where('external_account_id', $acct['external_account_id'])
                ->first();

            if ($existing === null) {
                $this->guard->ensureCanConnectAccount($workspace);
            }

            $account = AdvertisingAccount::query()->updateOrCreate(
                [
                    'workspace_id' => $workspace->id,
                    'provider' => $provider,
                    'external_account_id' => $acct['external_account_id'],
                ],
                [
                    'connection_id' => $connection->id,
                    'brand_id' => $existing->brand_id ?? $brandId,
                    'name' => $acct['name'],
                    'currency' => $acct['currency'],
                    'timezone' => $acct['timezone'],
                    'status' => $acct['status'],
                    'health' => $acct['status'] === 'active' ? 'healthy' : 'degraded',
                    'billing_status' => $acct['billing_status'],
                    'metadata' => $acct['metadata'],
                    'last_synced_at' => now(),
                ],
            );

            foreach ($adapter->discoverCapabilities($account) as $cap) {
                AdvertisingAccountCapability::query()->updateOrCreate(
                    [
                        'account_id' => $account->id,
                        'api_product' => $cap['api_product'],
                        'resource_type' => $cap['resource_type'],
                        'operation' => $cap['operation'],
                    ],
                    [
                        'workspace_id' => $workspace->id,
                        'provider' => $provider,
                        'state' => $cap['state']->value,
                        'required_permission' => $cap['required_permission'],
                        'api_version' => $adapter->apiVersion(),
                        'restriction_reason' => $cap['restriction_reason'],
                        'verified_at' => now(),
                    ],
                );
            }

            $connected++;
        }

        AdvertisingAudit::record($workspace, $actor, 'advertising.oauth_completed', 'AdvertisingConnection', $connection->id, [
            'provider' => $provider,
            'accounts_connected' => $connected,
        ]);

        return [
            'workspace_id' => $workspace->id,
            'provider' => $provider,
            'accounts_connected' => $connected,
        ];
    }

    private function stateKey(string $state): string
    {
        return "advertising:oauth_state:{$state}";
    }
}
