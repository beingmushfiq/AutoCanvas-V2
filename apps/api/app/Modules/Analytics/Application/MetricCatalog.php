<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Application;

/**
 * The metric dictionary (E10-01). Each metric says where it comes from and whether numbers from
 * different networks can be compared. Network-reported counts are never added across networks.
 */
final class MetricCatalog
{
    public const VERSION = 'v1';

    /** @var array<string, array{label: string, description: string, scope: string, kind: string, source: string, capability: string|null, comparable: bool}> */
    public const METRICS = [
        'followers' => ['label' => 'Followers', 'description' => 'People following the account at the end of each day, as the network counts them.', 'scope' => 'account', 'kind' => 'stock', 'source' => 'network', 'capability' => 'analytics.account.read', 'comparable' => false],
        'impressions' => ['label' => 'Impressions', 'description' => 'Times the account\'s content was shown. Each network counts views differently.', 'scope' => 'account', 'kind' => 'flow', 'source' => 'network', 'capability' => 'analytics.account.read', 'comparable' => false],
        'engagements' => ['label' => 'Engagements', 'description' => 'Interactions with the account\'s content (likes, comments, shares and more), as defined by each network.', 'scope' => 'account', 'kind' => 'flow', 'source' => 'network', 'capability' => 'analytics.account.read', 'comparable' => false],
        'post_impressions' => ['label' => 'Post impressions', 'description' => 'Times a post was shown since it was published.', 'scope' => 'post', 'kind' => 'lifetime', 'source' => 'network', 'capability' => 'analytics.content.read', 'comparable' => false],
        'post_likes' => ['label' => 'Likes', 'description' => 'Likes on a post since it was published.', 'scope' => 'post', 'kind' => 'lifetime', 'source' => 'network', 'capability' => 'analytics.content.read', 'comparable' => false],
        'post_comments' => ['label' => 'Comments', 'description' => 'Comments on a post since it was published.', 'scope' => 'post', 'kind' => 'lifetime', 'source' => 'network', 'capability' => 'analytics.content.read', 'comparable' => false],
        'posts_published' => ['label' => 'Posts published', 'description' => 'Posts AutoCanvas published to the account. Counted the same way everywhere, so it can be compared.', 'scope' => 'account', 'kind' => 'flow', 'source' => 'autocanvas', 'capability' => null, 'comparable' => true],
    ];

    /** Network metric name => our post metric key. */
    public const POST_METRICS = ['impressions' => 'post_impressions', 'likes' => 'post_likes', 'comments' => 'post_comments'];

    /** @return list<array<string, mixed>> */
    public static function definitions(): array
    {
        return array_map(fn (string $k, array $d) => ['key' => $k] + $d + ['version' => self::VERSION], array_keys(self::METRICS), self::METRICS);
    }
}
