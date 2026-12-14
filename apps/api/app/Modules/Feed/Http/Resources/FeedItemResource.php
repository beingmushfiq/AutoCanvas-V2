<?php

declare(strict_types=1);

namespace App\Modules\Feed\Http\Resources;

use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Tenancy\Application\WorkspaceContext;

/** Feed card data with full provenance. */
final class FeedItemResource
{
    /**
     * @param  array<string, bool>  $saved  item ids saved by the team
     * @param  array<string, list<string>>  $feedback  item id => this person's feedback types
     * @param  array{score: float, features: array<string, float>}|null  $rank
     * @return array<string, mixed>
     */
    public static function make(FeedItem $item, WorkspaceContext $ctx, array $saved, array $feedback, ?array $rank = null): array
    {
        $source = $item->source;
        $simulated = $source->kind === FeedSource::CONNECTED && $source->account?->provider_key === 'test_network';
        $actions = ['open_original', 'feedback'];
        if ($ctx->can('content.create')) {
            array_push($actions, 'save', 'create_from');
        }

        return [
            'id' => $item->id,
            'source' => [
                'id' => $source->id,
                'kind' => $source->kind,
                'title' => $source->title,
                'provider' => $source->kind === FeedSource::CONNECTED ? ($source->account->provider_key ?? 'unknown') : 'rss',
                'freshness' => $source->freshness(),
            ],
            'source_type' => $source->kind === FeedSource::CONNECTED ? 'connected_account' : 'followed_source',
            'authorization_basis' => $source->kind === FeedSource::CONNECTED ? 'Your connected account, with your permission' : 'A public feed published for readers',
            'is_simulated' => $simulated,
            'author_name' => $item->author_name,
            'title' => $item->title,
            'text_excerpt' => $item->text_excerpt,
            'canonical_url' => $item->canonical_url,
            'content_format' => $item->content_format,
            'language' => $item->language,
            'topics' => $item->topics,
            'metrics' => $item->metrics,
            'fields_collected' => $item->fields_collected,
            'published_at' => $item->published_at?->toIso8601String(),
            'collected_at' => $item->collected_at->toIso8601String(),
            'saved' => isset($saved[$item->id]),
            'my_feedback' => $feedback[$item->id] ?? [],
            'available_actions' => $actions,
            'rank' => $rank,
        ];
    }
}
