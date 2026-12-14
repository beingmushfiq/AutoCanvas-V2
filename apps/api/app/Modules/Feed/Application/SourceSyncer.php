<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Fetching\SafeFetcher;
use App\Modules\Feed\Fetching\UnsafeFetch;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\FeedReadingConnector;
use App\Shared\Http\Errors\ApiException;

/** Fetches one source and records freshness, checkpoints and failures with backoff. */
final class SourceSyncer
{
    public const FEED_TYPES = ['application/rss+xml', 'application/atom+xml', 'application/rdf+xml', 'application/xml', 'text/xml'];

    public const MAX_BYTES = 2 * 1024 * 1024;

    private const INTERVAL_MINUTES = 30;

    private const FAILING_AFTER = 5;

    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly FeedParser $parser,
        private readonly FeedIngestor $ingestor,
        private readonly ConnectorRegistry $registry,
        private readonly CredentialManager $credentials,
        private readonly CapabilityGuard $capabilities,
    ) {}

    /** @return int new items */
    public function sync(FeedSource $source): int
    {
        if ($source->status === FeedSource::PAUSED) {
            return 0;
        }
        try {
            [$entries, $checkpoint] = $source->kind === FeedSource::RSS ? $this->fetchRss($source) : $this->fetchConnected($source);
        } catch (UnsafeFetch|ConnectorException|ApiException $e) {
            $this->failed($source, $e->getMessage());

            return 0;
        }
        $new = $entries === [] ? 0 : $this->ingestor->store($source, $entries);
        $source->forceFill([
            'checkpoint' => $checkpoint, 'last_fetched_at' => now(), 'last_success_at' => now(), 'consecutive_failures' => 0,
            'last_error' => null, 'status' => FeedSource::ACTIVE, 'next_fetch_at' => now()->addMinutes(self::INTERVAL_MINUTES),
        ])->save();

        return $new;
    }

    /** @return array{0: list<FeedEntry>, 1: array<string, mixed>} */
    private function fetchRss(FeedSource $source): array
    {
        $checkpoint = $source->checkpoint ?? [];
        $headers = array_filter([
            'If-None-Match' => is_string($checkpoint['etag'] ?? null) ? $checkpoint['etag'] : null,
            'If-Modified-Since' => is_string($checkpoint['last_modified'] ?? null) ? $checkpoint['last_modified'] : null,
        ]);
        $result = $this->fetcher->get((string) $source->url, self::FEED_TYPES, self::MAX_BYTES, $headers);
        if ($result->notModified()) {
            return [[], $checkpoint];
        }
        $feed = $this->parser->parse($result->body);
        if ($feed === null) {
            throw new UnsafeFetch('not_a_feed', 'This address no longer returns an RSS or Atom feed.');
        }

        return [$feed->entries, ['etag' => $result->etag, 'last_modified' => $result->lastModified]];
    }

    /** @return array{0: list<FeedEntry>, 1: array<string, mixed>} */
    private function fetchConnected(FeedSource $source): array
    {
        $account = $source->account;
        if ($account === null) {
            throw new ApiException('feed.source_gone', 'This account is no longer connected.', 409);
        }
        $this->capabilities->ensure($account, 'feed.read_connected');
        $connector = $this->registry->get($account->provider_key);
        if (! $connector instanceof FeedReadingConnector) {
            throw new ApiException('capability.unavailable', 'This network doesn\'t share account posts with apps.', 409);
        }
        $cursor = $source->checkpoint['cursor'] ?? null;
        $page = $connector->fetchFeed($this->credentials->accessToken($account->connection), $account->provider_account_id, is_string($cursor) ? $cursor : null);

        return [$page['entries'], ['cursor' => $page['cursor']]];
    }

    private function failed(FeedSource $source, string $message): void
    {
        $failures = $source->consecutive_failures + 1;
        $source->forceFill([
            'last_fetched_at' => now(),
            'consecutive_failures' => $failures,
            'last_error' => mb_substr($message, 0, 500),
            'status' => $failures >= self::FAILING_AFTER ? FeedSource::FAILING : $source->status,
            // 30 min, 1 h, 2 h … capped at a day.
            'next_fetch_at' => now()->addMinutes(min(24 * 60, self::INTERVAL_MINUTES * 2 ** ($failures - 1))),
        ])->save();
    }
}
