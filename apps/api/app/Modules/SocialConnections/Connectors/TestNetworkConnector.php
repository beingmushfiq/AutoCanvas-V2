<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use App\Modules\Feed\Application\FeedEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "AutoCanvas Test Network": a simulated provider for development and contract tests. It follows
 * a real OAuth shape (state, PKCE S256, code exchange, refresh, revoke) without calling anything
 * external. The consent page in the web app lets a developer pick a scenario, which is carried in
 * the authorization code and tokens so every later call behaves consistently.
 *
 * Scenarios: full | limited (no publishing scope) | personal (account type can't publish) |
 * expiring (token expires at once and refresh fails, forcing reauthorization).
 *
 * Publishing stores posts in the cache keyed by idempotency key (provider-side deduplication).
 * Markers in the post text simulate provider behaviour on demand:
 *   [tn:timeout]    the post is created but the response is lost (unknown outcome)
 *   [tn:processing] accepted, goes live on the next status check
 *   [tn:ratelimit]  the first attempt is rate limited, the retry succeeds
 *   [tn:reject]     the network rejects the post permanently
 */
final class TestNetworkConnector implements FeedReadingConnector, ProviderConnector, PublishingConnector
{
    public const KEY = 'test_network';

    private const SCENARIOS = ['full', 'limited', 'personal', 'expiring'];

    /** @var array<string, list<string>> capability => scopes it needs */
    private const NEEDS = [
        'account.read_profile' => ['profile.read'],
        'feed.read_connected' => ['feed.read'],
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
            ['scope' => 'feed.read', 'reason' => 'Show the account\'s recent posts in the Social Hub.'],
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

    public function publishingLimits(): array
    {
        return ['max_text_length' => 500, 'max_media' => 4, 'media_types' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif']];
    }

    public function publish(string $accessToken, PublishRequest $request): PublishResult
    {
        $key = $this->postKey($request->idempotencyKey);
        $existing = Cache::get($key);
        if (is_array($existing)) {
            return $this->resultFrom($existing); // same request again: the same post, never a second one
        }
        if (str_contains($request->text, '[tn:reject]')) {
            throw new ConnectorException('rejected', 'The network rejected this post (simulated).');
        }
        if (str_contains($request->text, '[tn:ratelimit]') && Cache::add($key.':limited', true, 3600)) {
            throw new ConnectorException('rate_limited', 'Too many posts right now (simulated).', retryable: true, retryAfterSeconds: 30);
        }

        $id = 'tn-post-'.Str::lower(Str::random(12));
        $post = [
            'id' => $id,
            'status' => str_contains($request->text, '[tn:processing]') ? PublishResult::PROCESSING : PublishResult::PUBLISHED,
            'url' => rtrim($this->webUrl, '/').'/dev/test-network/posts/'.$id,
            'account' => $request->providerAccountId,
            'text' => $request->text,
            'media' => count($request->media),
        ];
        Cache::forever($key, $post);

        if (str_contains($request->text, '[tn:timeout]') && Cache::add($key.':timed-out', true, 3600)) {
            throw new ConnectorException('timeout', 'No response from the network (simulated).', unknownOutcome: true);
        }

        return $this->resultFrom($post);
    }

    public function reconcile(string $accessToken, string $providerAccountId, string $idempotencyKey): ?PublishResult
    {
        $post = Cache::get($this->postKey($idempotencyKey));
        if (! is_array($post) || $post['account'] !== $providerAccountId) {
            return null;
        }
        if ($post['status'] === PublishResult::PROCESSING) {
            // Simulated processing finishes by the time anyone checks.
            $post['status'] = PublishResult::PUBLISHED;
            Cache::forever($this->postKey($idempotencyKey), $post);

            return new PublishResult(PublishResult::PROCESSING, (string) $post['id'], (string) $post['url']);
        }

        return $this->resultFrom($post);
    }

    /** @param array<string, mixed> $post */
    private function resultFrom(array $post): PublishResult
    {
        return new PublishResult((string) $post['status'], (string) $post['id'], (string) $post['url']);
    }

    private function postKey(string $idempotencyKey): string
    {
        return 'test-network:post:'.$idempotencyKey;
    }

    /** Simulated sample posts used by fetchFeed: one every 3 hours per account. */
    private const SAMPLE_POSTS = [
        ['Behind the counter this morning: dialling in a new single-origin espresso.', ['coffee', 'behindthescenes']],
        ['Three ways to keep cold brew fresh at home. Thread below.', ['coldbrew', 'tips']],
        ['We asked customers what they want next: oat milk wins again.', ['community', 'poll']],
        ['Weekend hours are changing from next month. Plan your visit!', ['announcement']],
        ['Meet Ana, our head roaster, and the story behind our house blend.', ['team', 'coffee']],
        ['Latte art challenge results are in. Which one is your favourite?', ['latteart', 'community']],
        ['Sustainability update: all takeaway cups are now compostable.', ['sustainability']],
        ['New pastry pairing for the autumn menu: cardamom bun with flat white.', ['menu', 'coffee']],
    ];

    public function fetchFeed(string $accessToken, string $providerAccountId, ?string $cursor): array
    {
        $now = CarbonImmutable::now();
        $latestSlot = intdiv($now->getTimestamp(), 3 * 3600);
        $firstSlot = max($latestSlot - 23, $cursor !== null ? ((int) $cursor) + 1 : 0); // at most ~3 days back
        $entries = [];
        for ($slot = $firstSlot; $slot <= $latestSlot; $slot++) {
            [$text, $tags] = self::SAMPLE_POSTS[crc32($providerAccountId.':'.$slot) % count(self::SAMPLE_POSTS)];
            $seed = crc32($slot.$providerAccountId);
            $entries[] = new FeedEntry(
                externalId: "{$providerAccountId}:{$slot}",
                url: rtrim($this->webUrl, '/')."/dev/test-network/posts/{$providerAccountId}-{$slot}",
                title: null,
                text: $text.' #'.implode(' #', $tags),
                author: null,
                publishedAt: Carbon::createFromTimestamp($slot * 3 * 3600, 'UTC'),
                topics: $tags,
                format: 'post',
                language: 'en',
                metrics: [
                    ['key' => 'likes', 'value' => $seed % 400, 'captured_at' => $now->toIso8601String(), 'definition' => 'Likes reported by the Test Network (simulated)'],
                    ['key' => 'comments', 'value' => $seed % 37, 'captured_at' => $now->toIso8601String(), 'definition' => 'Comments reported by the Test Network (simulated)'],
                ],
                fieldsCollected: ['text', 'link', 'date', 'hashtags', 'likes', 'comments'],
            );
        }

        return ['entries' => $entries, 'cursor' => (string) $latestSlot];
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
