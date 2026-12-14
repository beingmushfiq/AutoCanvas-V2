<?php

declare(strict_types=1);

namespace App\Modules\Feed\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Feed\Application\FeedSourceService;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Http\Resources\FeedSourceResource;
use App\Modules\Feed\Jobs\SyncFeedSource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

final class FeedSourceController
{
    public function __construct(private readonly FeedSourceService $sources, private readonly AuditLog $audit) {}

    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        $this->sources->ensureConnectedSources($ctx->workspace);

        return FeedSourceResource::collection($ctx->workspace->feedSources()->with('account')->orderBy('kind')->orderBy('title')->get());
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2048'], 'brand_id' => ['sometimes', 'nullable', 'uuid']]);
        $url = trim((string) $data['url']);
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) !== 1) {
            $url = 'https://'.$url; // people often paste "example.com/feed"
        }
        $source = $this->sources->addRss($ctx, $url, isset($data['brand_id']) ? (string) $data['brand_id'] : null);

        return (new FeedSourceResource($source))->response()->setStatusCode(201);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, FeedSource $feedSource): FeedSourceResource
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in([FeedSource::ACTIVE, FeedSource::PAUSED])],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        if (array_key_exists('brand_id', $data)) {
            if ($feedSource->kind === FeedSource::CONNECTED) {
                throw new ApiException('feed.brand_from_account', 'A connected account\'s posts follow the brand the account is assigned to.', 422);
            }
            if ($data['brand_id'] !== null && ! $workspace->brands()->whereKey($data['brand_id'])->exists()) {
                throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['brand_id' => ['Choose a brand in this workspace.']]]);
            }
        }
        if (($data['status'] ?? null) === FeedSource::ACTIVE) {
            $data += ['consecutive_failures' => 0, 'next_fetch_at' => now()];
        }
        $feedSource->forceFill($data)->save();
        $this->audit->record('feed.source_updated', $workspace, $feedSource, array_intersect_key($data, ['status' => 1, 'brand_id' => 1]));

        return new FeedSourceResource($feedSource->refresh());
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, FeedSource $feedSource): Response
    {
        if ($feedSource->kind === FeedSource::CONNECTED) {
            throw new ApiException('feed.connected_source', 'Pause this source instead, or disconnect the account in Settings.', 422);
        }
        $this->audit->record('feed.source_removed', $workspace, $feedSource, ['url' => $feedSource->url, 'items' => FeedItem::query()->where('feed_source_id', $feedSource->id)->count()]);
        $feedSource->delete();

        return response()->noContent();
    }

    public function refresh(Workspace $workspace, FeedSource $feedSource): JsonResponse
    {
        if ($feedSource->status === FeedSource::PAUSED) {
            throw new ApiException('feed.source_paused', 'Resume this source before refreshing it.', 409);
        }
        if ($feedSource->last_fetched_at instanceof Carbon && $feedSource->last_fetched_at->gt(now()->subMinute())) {
            throw new ApiException('feed.refresh_too_soon', 'This source was checked less than a minute ago.', 429, [], ['Retry-After' => '60']);
        }
        SyncFeedSource::dispatch($feedSource->id);

        return new JsonResponse(['data' => ['queued' => true]], 202);
    }
}
