<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

/**
 * One adapter per provider (docs/INTEGRATIONS.md §4, ADR-0003). Provider-specific behaviour stays
 * inside the adapter; the rest of the app works with these provider-neutral types. Publishing,
 * feeds, metrics and inbox methods are added by the stages that need them.
 */
interface ProviderConnector
{
    public function key(): string;

    public function name(): string;

    public function description(): string;

    /** A development test provider: never real, never available in production. */
    public function isTest(): bool;

    /** @return list<array{scope: string, reason: string}> requested scopes and why */
    public function scopes(): array;

    /** @return list<string> capability keys this provider can ever offer */
    public function capabilityKeys(): array;

    public function authorizationUrl(string $state, string $codeChallenge, string $redirectUri): string;

    /** @throws ConnectorException */
    public function exchangeCode(string $code, string $codeVerifier, string $redirectUri): TokenSet;

    /** @throws ConnectorException with needsReauthorization when the grant is gone */
    public function refresh(string $refreshToken): TokenSet;

    /** Best effort; failures must not block local disconnection. */
    public function revoke(string $accessToken): void;

    /** @return list<DiscoveredAccount> */
    public function discoverAccounts(string $accessToken): array;

    /**
     * @param  list<string>  $grantedScopes
     * @return list<CapabilityResult>
     */
    public function inspectCapabilities(string $accessToken, DiscoveredAccount $account, array $grantedScopes): array;
}
