<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\SocialConnections\Connectors\CapabilityResult;
use App\Modules\SocialConnections\Connectors\DiscoveredAccount;
use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Connectors\TokenSet;

/**
 * Reusable connector contract harness (E05-05).
 * Reuse across TestNetworkConnector and future official social/advertising adapters.
 */
final class ConnectorContractSuite
{
    public static function assertBasicContract(ProviderConnector $connector): void
    {
        expect($connector->key())->toBeString()->not->toBe('')
            ->and($connector->name())->toBeString()->not->toBe('')
            ->and($connector->description())->toBeString()->not->toBe('')
            ->and($connector->capabilityKeys())->toBeArray()->not->toBeEmpty();

        foreach ($connector->scopes() as $scope) {
            expect($scope)->toHaveKeys(['scope', 'reason'])
                ->and($scope['scope'])->toBeString()->not->toBe('')
                ->and($scope['reason'])->toBeString()->not->toBe('');
        }

        $url = $connector->authorizationUrl('state-123', 'challenge-abc', 'https://app.example.test/callback');
        expect($url)->toBeString()->toContain('state-123');
    }

    public static function assertOAuthLifecycle(ProviderConnector $connector, string $code, string $verifier, string $redirectUri): void
    {
        $tokens = $connector->exchangeCode($code, $verifier, $redirectUri);
        expect($tokens)->toBeInstanceOf(TokenSet::class)
            ->and($tokens->accessToken)->toBeString()->not->toBe('');

        $accounts = $connector->discoverAccounts($tokens->accessToken);
        expect($accounts)->toBeArray()->not->toBeEmpty();
        foreach ($accounts as $account) {
            expect($account)->toBeInstanceOf(DiscoveredAccount::class);
            $caps = $connector->inspectCapabilities($tokens->accessToken, $account, $tokens->scopes);
            expect($caps)->toBeArray()->not->toBeEmpty();
            foreach ($caps as $cap) {
                expect($cap)->toBeInstanceOf(CapabilityResult::class)
                    ->and($cap->key)->toBeString()->not->toBe('');
            }
        }

        if ($tokens->refreshToken !== null) {
            $refreshed = $connector->refresh($tokens->refreshToken);
            expect($refreshed)->toBeInstanceOf(TokenSet::class)
                ->and($refreshed->accessToken)->toBeString()->not->toBe('');
        }

        $connector->revoke($tokens->accessToken);
    }
}
