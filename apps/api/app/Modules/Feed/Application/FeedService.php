<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use App\Modules\Feed\Domain\FeedFeedback;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedPreference;
use App\Modules\Feed\Domain\FeedSave;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Feed modes, filters, ranking context and personal feedback. */
final class FeedService
{
    public const MODES = ['for_you', 'connected', 'following', 'saved'];

    public const FEEDBACK = ['hide', 'not_relevant', 'more_like_this'];

    private const RANK_WINDOW_DAYS = 14;

    private const RANK_CANDIDATES = 500;

    /**
     * @param  array{mode?: string, q?: string, source_id?: string, brand_id?: string, format?: string, language?: string, since_days?: int|string}  $f
     * @return Builder<FeedItem>
     */
    public function query(WorkspaceContext $ctx, array $f): Builder
    {
        $mode = $f['mode'] ?? 'for_you';
        $q = FeedItem::query()->where('feed_items.workspace_id', $ctx->workspace->id)->with('source.account');

        match ($mode) {
            'connected' => $q->whereHas('source', fn (Builder $s) => $s->where('kind', FeedSource::CONNECTED)),
            'following' => $q->whereHas('source', fn (Builder $s) => $s->where('kind', FeedSource::RSS)),
            'saved' => $q->whereIn('id', FeedSave::query()->where('workspace_id', $ctx->workspace->id)->select('feed_item_id')),
            default => null,
        };
        if ($mode !== 'saved') {
            // Hidden or "not relevant" items disappear for the person who said so.
            $q->whereNotIn('id', FeedFeedback::query()->where('user_id', $ctx->user->id)->where('workspace_id', $ctx->workspace->id)
                ->whereIn('type', ['hide', 'not_relevant'])->select('feed_item_id'));
        }
        if (isset($f['q']) && trim($f['q']) !== '') {
            $term = '%'.addcslashes(mb_strtolower(trim($f['q'])), '%_\\').'%';
            $q->where(fn (Builder $w) => $w->whereRaw('LOWER(title) LIKE ?', [$term])->orWhereRaw('LOWER(text_excerpt) LIKE ?', [$term])->orWhereRaw('LOWER(topics) LIKE ?', [$term]));
        }
        if (isset($f['source_id'])) {
            $q->where('feed_source_id', $f['source_id']);
        }
        if (isset($f['brand_id'])) {
            // Sources without a brand apply to every brand.
            $q->whereHas('source', fn (Builder $s) => $s->where(fn (Builder $w) => $w->where('brand_id', $f['brand_id'])->orWhereNull('brand_id')));
        }
        if (isset($f['format'])) {
            $q->where('content_format', $f['format']);
        }
        if (isset($f['language'])) {
            $q->where('language', 'like', addcslashes($f['language'], '%_\\').'%');
        }
        if (isset($f['since_days'])) {
            $q->where('sort_at', '>=', now()->subDays((int) $f['since_days']));
        }

        return $q;
    }

    public function ranker(WorkspaceContext $ctx, ?string $brandId): FeedRanker
    {
        $brands = $ctx->workspace->brands()->with('approvedProfile')->when($brandId !== null, fn ($b) => $b->whereKey($brandId))->limit(20)->get();
        $topics = FeedPreference::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->first()->topics ?? [];

        $affinity = [];
        foreach (FeedSave::query()->join('feed_items', 'feed_items.id', '=', 'feed_saves.feed_item_id')
            ->where('feed_saves.workspace_id', $ctx->workspace->id)->selectRaw('feed_items.feed_source_id as source_id, count(*) as n')
            ->groupBy('feed_items.feed_source_id')->get() as $row) {
            $affinity[(string) $row->getAttribute('source_id')] = (int) $row->getAttribute('n');
        }
        foreach (FeedFeedback::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)
            ->whereIn('type', ['more_like_this', 'not_relevant'])->get(['feed_source_id', 'type']) as $fb) {
            $id = (string) $fb->getAttribute('feed_source_id');
            $affinity[$id] = ($affinity[$id] ?? 0) + ($fb->getAttribute('type') === 'more_like_this' ? 1 : -1);
        }

        return new FeedRanker(
            FeedRanker::brandTerms($brands),
            $topics,
            $affinity,
        );
    }

    /**
     * For You: the newest candidates from the last 14 days, ordered by score.
     *
     * @param  Builder<FeedItem>  $query
     * @return array{items: Collection<int, FeedItem>, scores: array<string, array{score: float, features: array<string, float>}>, next: int|null}
     */
    public function ranked(Builder $query, FeedRanker $ranker, int $offset, int $limit): array
    {
        $candidates = $query->where('sort_at', '>=', now()->subDays(self::RANK_WINDOW_DAYS))
            ->orderByDesc('sort_at')->limit(self::RANK_CANDIDATES)->get();
        $scores = [];
        foreach ($candidates as $item) {
            $s = $ranker->score($item);
            $scores[$item->id] = ['score' => $s['score'], 'features' => $s['features']];
        }
        $sorted = $candidates->sortByDesc(fn (FeedItem $i) => [$scores[$i->id]['score'], $i->sort_at->getTimestamp()])->values();
        $page = $sorted->slice($offset, $limit)->values();

        return ['items' => $page, 'scores' => $scores, 'next' => $offset + $limit < $sorted->count() ? $offset + $limit : null];
    }

    public function feedback(WorkspaceContext $ctx, FeedItem $item, string $type): void
    {
        FeedFeedback::query()->firstOrCreate(
            ['user_id' => $ctx->user->id, 'feed_item_id' => $item->id, 'type' => $type],
            ['workspace_id' => $ctx->workspace->id, 'feed_source_id' => $item->feed_source_id],
        );
        if ($type === 'more_like_this') {
            FeedFeedback::query()->where('user_id', $ctx->user->id)->where('feed_item_id', $item->id)->where('type', 'not_relevant')->delete();
        } elseif ($type === 'not_relevant') {
            FeedFeedback::query()->where('user_id', $ctx->user->id)->where('feed_item_id', $item->id)->where('type', 'more_like_this')->delete();
        }
    }

    /** Forgets everything the feed learned from this person in this workspace. */
    public function resetPersonalization(WorkspaceContext $ctx): void
    {
        FeedFeedback::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->delete();
        FeedPreference::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->delete();
    }

    /** @param list<string> $topics */
    public function setTopics(WorkspaceContext $ctx, array $topics): FeedPreference
    {
        $clean = Text::topics($topics, null);
        if (count($topics) > 8) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['topics' => ['Follow up to 8 topics.']]]);
        }

        return FeedPreference::query()->updateOrCreate(
            ['workspace_id' => $ctx->workspace->id, 'user_id' => $ctx->user->id],
            ['topics' => $clean],
        );
    }
}
