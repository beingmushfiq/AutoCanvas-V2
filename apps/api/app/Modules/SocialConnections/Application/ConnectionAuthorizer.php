<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Demo\Application\SimulationPolicy;
use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Domain\OAuthState;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The OAuth authorization-code flow with single-use state and PKCE (INTEGRATIONS.md §6).
 * Codes are exchanged server-side only; nothing secret ever reaches the browser.
 */
final class ConnectionAuthorizer
{
    public function __construct(
        private readonly ConnectorRegistry $registry,
        private readonly CredentialManager $credentials,
        private readonly AccountSync $sync,
        private readonly SecretVault $vault,
        private readonly WorkspaceAccess $access,
        private readonly AuditLog $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /** @return array{authorization_url: string, expires_at: string} */
    public function start(WorkspaceContext $ctx, string $providerKey, ?string $brandId): array
    {
        $connector = $this->registry->get($providerKey);
        self::ensureSimulationAllowed($connector->isTest(), $ctx->workspace);
        if ($brandId !== null && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($brandId)->exists()) {
            throw new ApiException('connection.unknown_brand', 'Choose a brand from this workspace.', 422, [
                'fields' => ['brand_id' => ['Choose a brand from this workspace.']],
            ]);
        }

        $this->entitlements->ensure($ctx->workspace, 'social_accounts');

        $state = Str::random(48);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $expires = now()->addMinutes((int) config('connectors.state_ttl_minutes'));

        OAuthState::query()->create([
            'state_hash' => hash('sha256', $state),
            'workspace_id' => $ctx->workspace->id,
            'user_id' => $ctx->user->id,
            'brand_id' => $brandId,
            'provider_key' => $connector->key(),
            'code_verifier' => $this->vault->encrypt($verifier),
            'expires_at' => $expires,
        ]);

        return [
            'authorization_url' => $connector->authorizationUrl($state, $challenge, $this->redirectUri($connector->key())),
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    /**
     * Finishes the flow for the signed-in user. Throws AuthorizationFailed with a stable code the
     * web app can explain; never echoes provider responses.
     *
     * @param  array{state?: string|null, code?: string|null, error?: string|null}  $params
     */
    public function complete(User $user, string $providerKey, array $params): SocialConnection
    {
        $connector = $this->registry->get($providerKey);
        $state = $this->consumeState($user, $connector->key(), (string) ($params['state'] ?? ''));

        if (! empty($params['error'])) {
            throw new AuthorizationFailed($params['error'] === 'access_denied' ? 'access_denied' : 'provider_error', $state->workspace_id);
        }
        // Permissions may have changed while the user was at the provider.
        $workspace = Workspace::query()->findOrFail($state->workspace_id);
        self::ensureSimulationAllowed($connector->isTest(), $workspace);
        $membership = $this->access->activeMembership($user, $workspace);
        if (! $membership || ! in_array('connection.manage', $membership->permissionKeys(), true)) {
            throw new AuthorizationFailed('forbidden', $state->workspace_id);
        }

        try {
            $tokens = $connector->exchangeCode((string) ($params['code'] ?? ''), $this->vault->decrypt($state->code_verifier), $this->redirectUri($connector->key()));
        } catch (ConnectorException) {
            throw new AuthorizationFailed('exchange_failed', $state->workspace_id);
        }

        return DB::transaction(function () use ($connector, $tokens, $state, $user, $workspace): SocialConnection {
            $connection = SocialConnection::query()->firstOrNew([
                'workspace_id' => $state->workspace_id,
                'provider_key' => $connector->key(),
                'provider_subject_id' => $tokens->subjectId,
            ]);
            $reconnected = $connection->exists;
            $connection->forceFill([
                'display_name' => $tokens->subjectName,
                'connected_by' => $user->id,
                'status' => SocialConnection::ACTIVE,
                'scopes' => $tokens->scopes,
                'last_error' => null,
            ])->save();

            $this->credentials->store($connection, $tokens);
            $this->sync->sync($connection, $connector, $tokens->accessToken, $state->brand_id);
            $this->audit->record($reconnected ? 'connection.reauthorized' : 'connection.authorized', $workspace, $connection, [
                'provider' => $connector->key(),
                'granted_scopes' => $tokens->scopes,
            ], $user);

            return $connection;
        });
    }

    private function consumeState(User $user, string $providerKey, string $state): OAuthState
    {
        $record = OAuthState::query()->where('state_hash', hash('sha256', $state))->first();
        $valid = $record
            && $record->provider_key === $providerKey
            && $record->user_id === $user->id
            && $record->used_at === null
            && $record->expires_at->isFuture();
        // Single use, even when concurrent callbacks race.
        if (! $valid || OAuthState::query()->whereKey($record->id)->whereNull('used_at')->update(['used_at' => now()]) !== 1) {
            throw new AuthorizationFailed('invalid_state', $record?->workspace_id);
        }

        return $record;
    }

    private function redirectUri(string $providerKey): string
    {
        return rtrim((string) config('connectors.callback_base_url'), '/')."/api/v1/oauth/{$providerKey}/callback";
    }

    /** The simulated network connects only where SimulationPolicy allows it (D-235). */
    private static function ensureSimulationAllowed(bool $isTest, Workspace $workspace): void
    {
        if ($isTest && ! SimulationPolicy::allowsTestNetwork($workspace)) {
            throw new ApiException('connection.provider_unavailable', 'This network can\'t be connected yet.', 404);
        }
    }
}
