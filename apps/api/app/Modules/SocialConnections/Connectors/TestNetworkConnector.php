<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * "AutoCanvas Test Network": a simulated provider for development and contract tests. It follows
 * a real OAuth shape (state, PKCE S256, code exchange, refresh, revoke) without calling anything
 * external. The consent page in the web app lets a developer pick a scenario, which is carried in
 * the authorization code and tokens so every later call behaves consistently.
 *
 * Scenarios: full | limited (no publishing scope) | personal (account type can't publish) |
 * expiring (token expires at once and refresh fails, forcing reauthorization).
 */
final class TestNetworkConnector implements ProviderConnector
{
    public const KEY = 'test_network';

    private const SCENARIOS = ['full', 'limited', 'personal', 'expiring'];

    /** @var array<string, list<string>> capability => scopes it needs */
    private const NEEDS = [
        'account.read_profile' => ['profile.read'],
        'content.publish.text' => ['posts.write'],
        'content.publish.image' => ['posts.write'],
        'content.publish.carousel' => ['posts.write'],
        'content.publish.video' => ['posts.write'],
        'comments.read' => ['comments.manage'],
        'comments.reply' => ['comments.manage'],
        'analytics.account.read' => ['insights.read'],
        'analytics.content.read' => ['insights.read'],
    ];

    public function __construct(private readonly string $webUrl) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'AutoCanvas Test Network';
    }

    public function description(): string
    {
        return 'A simulated network for development and testing. Nothing is posted anywhere real.';
    }

    public function isTest(): bool
    {
        return true;
    }

    public function scopes(): array
    {
        return [
            ['scope' => 'profile.read', 'reason' => 'Show the connected account\'s name and picture.'],
            ['scope' => 'posts.write', 'reason' => 'Publish the content you approve.'],
            ['scope' => 'comments.manage', 'reason' => 'Read and reply to comments in the Inbox.'],
            ['scope' => 'insights.read', 'reason' => 'Show performance in Analytics.'],
        ];
    }

    public function capabilityKeys(): array
    {
        return array_keys(self::NEEDS);
    }

    public function authorizationUrl(string $state, string $codeChallenge, string $redirectUri): string
    {
        return rtrim($this->webUrl, '/').'/dev/test-network/consent?'.http_build_query([
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', array_column($this->scopes(), 'scope')),
        ]);
    }

    public function exchangeCode(string $code, string $codeVerifier, string $redirectUri): TokenSet
    {
        // code = "tn.<scenario>.<challenge>"
        $parts = explode('.', $code, 3);
        if (count($parts) !== 3 || $parts[0] !== 'tn' || ! in_array($parts[1], self::SCENARIOS, true)) {
            throw new ConnectorException('invalid_grant', 'The authorization code is not valid.');
        }
        $expected = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        if (! hash_equals($parts[2], $expected)) {
            throw new ConnectorException('invalid_grant', 'PKCE verification failed.');
        }

        return $this->tokens($parts[1]);
    }

    public function refresh(string $refreshToken): TokenSet
    {
        $scenario = explode('.', $refreshToken)[1] ?? '';
        if ($scenario === 'expiring' || ! in_array($scenario, self::SCENARIOS, true)) {
            throw new ConnectorException('invalid_grant', 'The account owner revoked access.', needsReauthorization: true);
        }

        return $this->tokens($scenario);
    }

    public function revoke(string $accessToken): void
    {
        // Nothing to call: the simulated grant simply ends.
    }

    public function discoverAccounts(string $accessToken): array
    {
        return match ($this->scenarioOf($accessToken)) {
            'personal' => [new DiscoveredAccount('tn-acct-personal', 'personal', 'Test Personal Profile', 'test.personal')],
            default => [
                new DiscoveredAccount('tn-acct-page', 'business', 'Test Business Page', 'test.business'),
                new DiscoveredAccount('tn-acct-creator', 'creator', 'Test Creator Profile', 'test.creator'),
            ],
        };
    }

    public function inspectCapabilities(string $accessToken, DiscoveredAccount $account, array $grantedScopes): array
    {
        $results = [];
        foreach (self::NEEDS as $key => $scopes) {
            $missing = array_values(array_diff($scopes, $grantedScopes));
            $results[] = match (true) {
                $missing !== [] => new CapabilityResult($key, CapabilityResult::SCOPE_MISSING, 'Reconnect and allow: '.implode(', ', $missing).'.', $scopes),
                str_starts_with($key, 'content.publish.') && $account->type === 'personal' => new CapabilityResult($key, CapabilityResult::ACCOUNT_INELIGIBLE, 'Personal profiles can\'t publish through apps. Switch to a business or creator account.', $scopes),
                $key === 'content.publish.video' => new CapabilityResult($key, CapabilityResult::APPROVAL_REQUIRED, 'Video publishing needs separate app review by the network.', $scopes),
                default => new CapabilityResult($key, CapabilityResult::AVAILABLE, null, $scopes),
            };
        }

        return $results;
    }

    private function tokens(string $scenario): TokenSet
    {
        $scopes = array_column($this->scopes(), 'scope');
        if ($scenario === 'limited') {
            $scopes = array_values(array_diff($scopes, ['posts.write', 'comments.manage']));
        }

        return new TokenSet(
            accessToken: "tnat.{$scenario}.".Str::random(40),
            refreshToken: "tnrt.{$scenario}.".Str::random(40),
            expiresAt: $scenario === 'expiring' ? CarbonImmutable::now()->addMinute() : CarbonImmutable::now()->addHour(),
            scopes: $scopes,
            subjectId: "tn-user-{$scenario}",
            subjectName: 'Test Network user ('.$scenario.')',
        );
    }

    private function scenarioOf(string $accessToken): string
    {
        return explode('.', $accessToken)[1] ?? 'full';
    }
}
