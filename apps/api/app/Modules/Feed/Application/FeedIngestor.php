<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSource;

/** Stores normalized entries, deduplicating by canonical URL (or source + external id). */
final class FeedIngestor
{
    /**
     * @param  list<FeedEntry>  $entries
     * @return int number of new items
     */
    public function store(FeedSource $source, array $entries): int
    {
        $now = now();
        $new = 0;
        foreach ($entries as $entry) {
            $key = self::dedupeKey($source, $entry);
            $existing = FeedItem::query()->where('workspace_id', $source->workspace_id)->where('dedupe_key', $key)->first();
            if ($existing !== null) {
                if ($existing->feed_source_id === $source->id && $entry->metrics !== []) {
                    $existing->update(['metrics' => $entry->metrics]); // refresh metric snapshot
                }

                continue;
            }
            // A future publish date can't jump the queue.
            $sortAt = $entry->publishedAt !== null && $entry->publishedAt->lt($now) ? $entry->publishedAt : $now;
            $item = FeedItem::query()->create([
                'workspace_id' => $source->workspace_id,
                'feed_source_id' => $source->id,
                'dedupe_key' => $key,
                'external_id' => $entry->externalId,
                'canonical_url' => $entry->url,
                'author_name' => $entry->author,
                'title' => $entry->title,
                'text_excerpt' => $entry->text,
                'content_format' => $entry->format,
                'language' => $entry->language,
                'topics' => $entry->topics,
                'metrics' => $entry->metrics,
                'fields_collected' => $entry->fieldsCollected,
                'published_at' => $entry->publishedAt,
                'collected_at' => $now,
                'sort_at' => $sortAt,
            ]);
            $new++;
            app(AutomationEvents::class)->emit('keyword.detected', $source->workspace_id, "feed:{$item->id}", [
                'feed_item_id' => $item->id, 'brand_id' => $source->brand_id, 'title' => $item->title, 'text' => $item->text_excerpt, 'url' => $item->canonical_url,
            ], $sortAt);
        }
        if ($new > 0) {
            $source->increment('items_collected', $new);
        }

        return $new;
    }

    public static function dedupeKey(FeedSource $source, FeedEntry $entry): string
    {
        $url = $entry->url !== null ? self::normalizeUrl($entry->url) : null;

        return hash('sha256', $url !== null ? 'url:'.$url : 'id:'.$source->id.':'.$entry->externalId);
    }

    /** Lower-cases scheme and host, drops fragments and tracking parameters. */
    public static function normalizeUrl(string $url): ?string
    {
        $p = parse_url($url);
        if (! isset($p['scheme'], $p['host'])) {
            return null;
        }
        parse_str($p['query'] ?? '', $query);
        $query = array_filter($query, fn ($k) => ! preg_match('/^(utm_|fbclid$|gclid$|mc_)/i', (string) $k), ARRAY_FILTER_USE_KEY);
        ksort($query);
        $path = rtrim($p['path'] ?? '', '/');

        return strtolower($p['scheme']).'://'.strtolower($p['host']).(isset($p['port']) ? ':'.$p['port'] : '').$path.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
