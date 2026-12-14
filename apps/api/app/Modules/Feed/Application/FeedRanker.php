<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSource;
use Illuminate\Support\Collection;

/**
 * Ranking v1: a transparent weighted sum of four features, each between 0 and 1.
 * Raw engagement is deliberately not used: numbers from different networks aren't comparable.
 */
final class FeedRanker
{
    public const VERSION = 'v1';

    public const WEIGHTS = ['freshness' => 0.35, 'brand' => 0.25, 'topics' => 0.2, 'affinity' => 0.2];

    private const HALF_LIFE_HOURS = 48;

    /**
     * @param  array<string, string>  $brandTerms  term => brand name
     * @param  list<string>  $topics  topics the person follows
     * @param  array<string, int>  $affinity  source id => (saves + more like this − not relevant)
     */
    public function __construct(
        private readonly array $brandTerms,
        private readonly array $topics,
        private readonly array $affinity,
    ) {}

    /**
     * @param  Collection<int, Brand>  $brands
     * @return array<string, string>
     */
    public static function brandTerms(Collection $brands): array
    {
        $terms = [];
        foreach ($brands as $brand) {
            $profile = $brand->approvedProfile?->profile;
            if (! is_array($profile)) {
                continue;
            }
            $candidates = [
                ...array_column(array_filter($profile['content_pillars'] ?? [], fn ($p) => $p['enabled'] ?? true), 'name'),
                ...array_column($profile['products'] ?? [], 'name'),
                ...array_column($profile['competitors'] ?? [], 'name'),
                ...($profile['voice']['preferred_terms'] ?? []),
            ];
            foreach ($candidates as $term) {
                $term = mb_strtolower(trim((string) $term));
                if (mb_strlen($term) >= 3 && mb_strlen($term) <= 60) {
                    $terms[$term] ??= $brand->name;
                }
            }
        }

        return $terms;
    }

    /** @return array{score: float, features: array<string, float>, evidence: array{brand_terms: list<string>, brand_names: list<string>, topics: list<string>, affinity: int, age_hours: int}} */
    public function score(FeedItem $item): array
    {
        $text = $item->searchableText();
        $ageHours = max(0, (int) $item->sort_at->diffInHours(now(), true));
        $brandMatches = array_values(array_filter(array_keys($this->brandTerms), fn (string $t) => self::mentions($text, $t)));
        $topicMatches = array_values(array_filter($this->topics, fn (string $t) => in_array($t, $item->topics, true) || self::mentions($text, $t)));
        $affinity = $this->affinity[$item->feed_source_id] ?? 0;

        $features = [
            'freshness' => round(0.5 ** ($ageHours / self::HALF_LIFE_HOURS), 3),
            'brand' => round(min(1, count($brandMatches) / 2), 3),
            'topics' => round(min(1, (float) count($topicMatches)), 3),
            'affinity' => round((tanh($affinity / 3) + 1) / 2, 3),
        ];
        $score = 0.0;
        foreach (self::WEIGHTS as $k => $w) {
            $score += $w * $features[$k];
        }

        return [
            'score' => round($score, 4),
            'features' => $features,
            'evidence' => [
                'brand_terms' => array_slice($brandMatches, 0, 5),
                'brand_names' => array_values(array_unique(array_map(fn ($t) => $this->brandTerms[$t], $brandMatches))),
                'topics' => $topicMatches,
                'affinity' => $affinity,
                'age_hours' => $ageHours,
            ],
        ];
    }

    /**
     * Plain-language reasons built only from the recorded evidence (Design.md §4.2).
     *
     * @return array{reasons: list<string>, sufficient_evidence: bool}
     */
    public function explain(FeedItem $item, FeedSource $source): array
    {
        $e = $this->score($item)['evidence'];
        $reasons = [];
        if ($e['brand_terms'] !== []) {
            $reasons[] = 'It mentions '.self::list(array_map(fn ($t) => "“{$t}”", $e['brand_terms'])).' from '.self::list($e['brand_names']).'’s brand profile.';
        }
        if ($e['topics'] !== []) {
            $reasons[] = 'It matches topics you follow: '.self::list($e['topics']).'.';
        }
        if ($e['affinity'] > 0) {
            $reasons[] = 'You or your team saved, or asked for more, posts from '.$source->title.'.';
        } elseif ($e['affinity'] < 0) {
            $reasons[] = 'You marked posts from '.$source->title.' as not relevant, so it ranks lower.';
        }
        $sufficient = $reasons !== [];
        $reasons[] = $e['age_hours'] < 1 ? 'It was published within the last hour.' : 'It was published about '.$e['age_hours'].' hours ago; newer posts rank higher.';
        $reasons[] = $source->kind === FeedSource::CONNECTED
            ? 'It comes from your connected account '.$source->title.'.'
            : 'It comes from a feed your workspace follows: '.$source->title.'.';

        return ['reasons' => $reasons, 'sufficient_evidence' => $sufficient];
    }

    private static function mentions(string $text, string $term): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/u', $text) === 1;
    }

    /** @param list<string> $items */
    private static function list(array $items): string
    {
        return count($items) <= 1 ? (string) ($items[0] ?? '') : implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }
}
