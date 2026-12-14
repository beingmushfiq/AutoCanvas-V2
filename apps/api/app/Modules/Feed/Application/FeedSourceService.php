<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Fetching\SafeFetcher;
use App\Modules\Feed\Fetching\UnsafeFetch;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\FeedReadingConnector;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class FeedSourceService
{
    public const MAX_SOURCES = 50;

    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly FeedParser $parser,
        private readonly FeedIngestor $ingestor,
        private readonly ConnectorRegistry $registry,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Follows an RSS/Atom feed. A website address works too when its page links to a feed.
     * The feed is fetched once now so problems are reported straight away.
     */
    public function addRss(WorkspaceContext $ctx, string $url, ?string $brandId): FeedSource
    {
        $ws = $ctx->workspace;
        if ($ws->feedSources()->where('kind', FeedSource::RSS)->count() >= self::MAX_SOURCES) {
            throw new ApiException('feed.source_limit', 'A workspace can follow up to '.self::MAX_SOURCES.' feeds.', 422);
        }
        $this->ensureBrand($ws, $brandId);
        $this->ensureNew($ws, $url);

        try {
            $result = $this->fetcher->get($url, [...SourceSyncer::FEED_TYPES, 'text/html'], SourceSyncer::MAX_BYTES);
            if (! $this->parser->isXml($result->body)) {
                $feedUrl = $this->parser->discoverFeedUrl($result->body, $result->finalUrl);
                if ($feedUrl === null) {
                    throw new UnsafeFetch('not_a_feed', 'No RSS or Atom feed was found at this address. Try the site\'s feed link.');
                }
                $url = $feedUrl;
                $this->ensureNew($ws, $url);
                $result = $this->fetcher->get($url, SourceSyncer::FEED_TYPES, SourceSyncer::MAX_BYTES);
            }
        } catch (UnsafeFetch $e) {
            throw new ApiException('feed.fetch_failed', $e->getMessage(), 422, ['reason' => $e->reason]);
        }
        $feed = $this->parser->parse($result->body);
        if ($feed === null) {
            throw new ApiException('feed.fetch_failed', 'This address doesn\'t return an RSS or Atom feed AutoCanvas can read.', 422, ['reason' => 'not_a_feed']);
        }

        return DB::transaction(function () use ($ctx, $ws, $url, $brandId, $feed, $result): FeedSource {
            $source = FeedSource::query()->create([
                'workspace_id' => $ws->id, 'brand_id' => $brandId, 'kind' => FeedSource::RSS,
                'url' => $url, 'url_hash' => self::urlHash($url), 'title' => $feed->title, 'site_url' => $feed->siteUrl,
                'checkpoint' => ['etag' => $result->etag, 'last_modified' => $result->lastModified],
                'last_fetched_at' => now(), 'last_success_at' => now(), 'next_fetch_at' => now()->addMinutes(30),
                'created_by' => $ctx->user->id,
            ]);
            $this->ingestor->store($source, $feed->entries);
            $this->audit->record('feed.source_added', $ws, $source, ['kind' => 'rss', 'url' => $url]);

            return $source->refresh();
        });
    }

    /** Every connected account whose network can share posts becomes a source automatically. */
    public function ensureConnectedSources(Workspace $workspace): void
    {
        $accounts = SocialAccount::query()->where('workspace_id', $workspace->id)->where('status', 'active')->get();
        foreach ($accounts as $account) {
            if (! (($this->registry->available()[$account->provider_key] ?? null) instanceof FeedReadingConnector)) {
                continue;
            }
            $source = FeedSource::query()->firstOrCreate(
                ['workspace_id' => $workspace->id, 'social_account_id' => $account->id],
                ['kind' => FeedSource::CONNECTED, 'title' => $account->display_name, 'brand_id' => $account->brand_id, 'next_fetch_at' => now()],
            );
            if ($source->brand_id !== $account->brand_id || $source->title !== $account->display_name) {
                $source->update(['brand_id' => $account->brand_id, 'title' => $account->display_name]);
            }
        }
    }

    public static function urlHash(string $url): string
    {
        return hash('sha256', FeedIngestor::normalizeUrl($url) ?? $url);
    }

    private function ensureNew(Workspace $ws, string $url): void
    {
        if ($ws->feedSources()->where('url_hash', self::urlHash($url))->exists()) {
            throw new ApiException('feed.source_exists', 'You already follow this feed.', 409);
        }
    }

    private function ensureBrand(Workspace $ws, ?string $brandId): void
    {
        if ($brandId !== null && ! $ws->brands()->whereKey($brandId)->exists()) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['brand_id' => ['Choose a brand in this workspace.']]]);
        }
    }
}
