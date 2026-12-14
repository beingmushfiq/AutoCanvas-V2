<?php

declare(strict_types=1);

namespace App\Modules\Feed\Http\Controllers;

use App\Modules\Feed\Application\FeedRanker;
use App\Modules\Feed\Application\FeedService;
use App\Modules\Feed\Application\FeedSourceService;
use App\Modules\Feed\Domain\FeedFeedback;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedPreference;
use App\Modules\Feed\Domain\FeedSave;
use App\Modules\Feed\Domain\FeedSavedView;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Http\Resources\FeedItemResource;
use App\Modules\Feed\Jobs\SyncFeedSource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

final class FeedController
{
    public function __construct(private readonly FeedService $feed, private readonly FeedSourceService $sources) {}

    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate(self::filterRules() + [
            'cursor' => ['sometimes', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $this->primeSources($ctx->workspace);
        $limit = (int) ($f['limit'] ?? 20);
        $mode = $f['mode'] ?? 'for_you';
        $query = $this->feed->query($ctx, $f);

        if ($mode === 'for_you') {
            $offset = isset($f['cursor']) ? (int) base64_decode((string) $f['cursor'], true) : 0;
            $ranked = $this->feed->ranked($query, $this->feed->ranker($ctx, $f['brand_id'] ?? null), max(0, $offset), $limit);
            $items = $ranked['items'];
            $scores = $ranked['scores'];
            $next = $ranked['next'] !== null ? base64_encode((string) $ranked['next']) : null;
        } else {
            $page = $query->orderByDesc('sort_at')->orderByDesc('id')->cursorPaginate($limit, ['*'], 'cursor', $f['cursor'] ?? null);
            /** @var Collection<int, FeedItem> $items */
            $items = collect($page->items());
            $scores = [];
            $next = $page->nextCursor()?->encode();
        }

        [$saved, $feedback] = $this->personal($ctx, array_values(array_map('strval', $items->pluck('id')->all())));

        return new JsonResponse([
            'data' => $items->map(fn (FeedItem $i) => FeedItemResource::make($i, $ctx, $saved, $feedback, $scores[$i->id] ?? null))->all(),
            'meta' => [
                'next_cursor' => $next,
                'has_more' => $next !== null,
                'ranking_version' => $mode === 'for_you' ? FeedRanker::VERSION : null,
                'coverage' => $this->coverage($ctx->workspace),
            ],
        ]);
    }

    public function explanation(WorkspaceContext $ctx, Workspace $workspace, FeedItem $feedItem): JsonResponse
    {
        $ranker = $this->feed->ranker($ctx, null);
        $score = $ranker->score($feedItem);
        $explained = $ranker->explain($feedItem, $feedItem->source);

        return new JsonResponse(['data' => [
            'feed_item_id' => $feedItem->id,
            'ranking_version' => FeedRanker::VERSION,
            'reasons' => $explained['reasons'],
            'sufficient_evidence' => $explained['sufficient_evidence'],
            'features' => collect(FeedRanker::WEIGHTS)->map(fn (float $w, string $k) => ['key' => $k, 'value' => $score['features'][$k], 'weight' => $w])->values()->all(),
            'score' => $score['score'],
        ]]);
    }

    public function save(WorkspaceContext $ctx, Workspace $workspace, FeedItem $feedItem): Response
    {
        FeedSave::query()->firstOrCreate(['workspace_id' => $workspace->id, 'feed_item_id' => $feedItem->id], ['saved_by' => $ctx->user->id]);

        return response()->noContent();
    }

    public function unsave(Workspace $workspace, FeedItem $feedItem): Response
    {
        FeedSave::query()->where('workspace_id', $workspace->id)->where('feed_item_id', $feedItem->id)->delete();

        return response()->noContent();
    }

    public function feedback(Request $request, WorkspaceContext $ctx, Workspace $workspace, FeedItem $feedItem): Response
    {
        $type = (string) $request->validate(['type' => ['required', Rule::in(FeedService::FEEDBACK)]])['type'];
        $this->feed->feedback($ctx, $feedItem, $type);

        return response()->noContent();
    }

    public function removeFeedback(WorkspaceContext $ctx, Workspace $workspace, FeedItem $feedItem, string $type): Response
    {
        if (! in_array($type, FeedService::FEEDBACK, true)) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        FeedFeedback::query()->where('user_id', $ctx->user->id)->where('feed_item_id', $feedItem->id)->where('type', $type)->delete();

        return response()->noContent();
    }

    public function preferences(WorkspaceContext $ctx): JsonResponse
    {
        $pref = FeedPreference::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->first();

        return new JsonResponse(['data' => [
            'topics' => $pref->topics ?? [],
            'feedback_count' => FeedFeedback::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->count(),
        ]]);
    }

    public function updatePreferences(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        /** @var list<string> $topics */
        $topics = $request->validate(['topics' => ['present', 'array', 'max:8'], 'topics.*' => ['string', 'min:2', 'max:40']])['topics'];
        $this->feed->setTopics($ctx, $topics);

        return $this->preferences($ctx);
    }

    public function resetPreferences(WorkspaceContext $ctx): JsonResponse
    {
        $this->feed->resetPersonalization($ctx);

        return $this->preferences($ctx);
    }

    public function views(WorkspaceContext $ctx): JsonResponse
    {
        $views = $ctx->workspace->feedViews()->where('user_id', $ctx->user->id)->orderBy('name')->get();

        return new JsonResponse(['data' => $views->map(fn (FeedSavedView $v) => self::view($v))->all()]);
    }

    public function storeView(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:1', 'max:100'], 'filters' => ['required', 'array']]);
        $filters = validator((array) $data['filters'], self::filterRules())->validate();
        if ($ctx->workspace->feedViews()->where('user_id', $ctx->user->id)->count() >= 20) {
            throw new ApiException('feed.view_limit', 'You can keep up to 20 saved views.', 422);
        }
        $view = $ctx->workspace->feedViews()->create(['user_id' => $ctx->user->id, 'name' => $data['name'], 'filters' => $filters]);

        return new JsonResponse(['data' => self::view($view)], 201);
    }

    public function destroyView(WorkspaceContext $ctx, Workspace $workspace, FeedSavedView $feedView): Response
    {
        if ($feedView->user_id !== $ctx->user->id) {
            throw new ApiException('not_found', 'Not found.', 404); // views are personal
        }
        $feedView->delete();

        return response()->noContent();
    }

    /** @return array<string, list<mixed>> */
    public static function filterRules(): array
    {
        return [
            'mode' => ['sometimes', Rule::in(FeedService::MODES)],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'source_id' => ['sometimes', 'uuid'],
            'brand_id' => ['sometimes', 'uuid'],
            'format' => ['sometimes', Rule::in(['post', 'article', 'image', 'video'])],
            'language' => ['sometimes', 'string', 'regex:/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/'],
            'since_days' => ['sometimes', Rule::in(['1', '7', '30', 1, 7, 30])],
        ];
    }

    /** Creates sources for newly connected accounts and fetches any that never ran. */
    private function primeSources(Workspace $workspace): void
    {
        $this->sources->ensureConnectedSources($workspace);
        $workspace->feedSources()->whereNull('last_fetched_at')->where('status', FeedSource::ACTIVE)->pluck('id')
            ->each(fn (string $id) => SyncFeedSource::dispatch($id));
    }

    /**
     * @param  list<string>  $ids
     * @return array{0: array<string, bool>, 1: array<string, list<string>>}
     */
    private function personal(WorkspaceContext $ctx, array $ids): array
    {
        $saved = FeedSave::query()->where('workspace_id', $ctx->workspace->id)->whereIn('feed_item_id', $ids)->pluck('feed_item_id')
            ->mapWithKeys(fn ($id) => [(string) $id => true])->all();
        $feedback = [];
        foreach (FeedFeedback::query()->where('user_id', $ctx->user->id)->whereIn('feed_item_id', $ids)->get(['feed_item_id', 'type']) as $fb) {
            $feedback[(string) $fb->getAttribute('feed_item_id')][] = (string) $fb->getAttribute('type');
        }

        return [$saved, $feedback];
    }

    /** @return array<string, int> */
    private function coverage(Workspace $workspace): array
    {
        $sources = $workspace->feedSources()->get();

        return [
            'sources' => $sources->count(),
            'connected' => $sources->where('kind', FeedSource::CONNECTED)->count(),
            'followed' => $sources->where('kind', FeedSource::RSS)->count(),
            'failing' => $sources->filter(fn (FeedSource $s) => in_array($s->freshness(), ['failing', 'stale'], true))->count(),
        ];
    }

    /** @return array<string, mixed> */
    private static function view(FeedSavedView $v): array
    {
        return ['id' => $v->id, 'name' => $v->name, 'filters' => $v->filters, 'created_at' => $v->created_at->toIso8601String()];
    }
}
