<?php

declare(strict_types=1);

namespace App\Modules\Content\Http\Controllers;

use App\Modules\Content\Application\ContentService;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Content\Http\Resources\ContentItemResource;
use App\Modules\Publishing\Application\PublishingService;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class ContentController
{
    public function __construct(private readonly ContentService $content, private readonly PublishingService $publishing) {}

    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate(['brand_id' => ['sometimes', 'uuid'], 'status' => ['sometimes', 'string', 'max:30']]);
        $page = $ctx->workspace->contents()->with(['currentVersion'])->withMin(['destinations as next_scheduled_at' => fn ($q) => $q->where('status', 'scheduled')], 'scheduled_at')
            ->when(isset($f['brand_id']), fn ($q) => $q->where('brand_id', $f['brand_id']))
            ->when(isset($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->orderByDesc('updated_at')->orderByDesc('id')->cursorPaginate(30);

        return new JsonResponse([
            'data' => collect($page->items())->map(function (ContentItem $item): array {
                /** @var ContentVersion $v */
                $v = $item->currentVersion;

                return [
                    'id' => $item->id, 'brand_id' => $item->brand_id, 'title' => $item->title, 'status' => $item->status,
                    'current_version_number' => $v->version_number,
                    'text_preview' => mb_substr($v->body['text'], 0, 160),
                    'destination_count' => count($v->body['destinations']),
                    'next_scheduled_at' => is_string($item->getAttribute('next_scheduled_at')) ? Carbon::parse($item->getAttribute('next_scheduled_at'))->toIso8601String() : null,
                    'updated_at' => $item->updated_at->toIso8601String(),
                ];
            })->all(),
            'meta' => CursorPage::meta($page),
        ]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([...$this->bodyRules(), 'brand_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:1', 'max:200']]);

        return (new ContentItemResource($this->content->create($ctx, $data)))->response()->setStatusCode(201);
    }

    public function show(Workspace $workspace, ContentItem $content): ContentItemResource
    {
        return new ContentItemResource($content);
    }

    public function saveVersion(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): JsonResponse
    {
        $data = $request->validate([...$this->bodyRules(), 'base_version_id' => ['required', 'uuid'], 'title' => ['sometimes', 'string', 'min:1', 'max:200'], 'change_summary' => ['sometimes', 'nullable', 'string', 'max:500']]);

        return (new ContentItemResource($this->content->saveVersion($ctx, $content, $data)))->response()->setStatusCode(201);
    }

    public function submit(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): ContentItemResource
    {
        $reviewer = $request->validate(['reviewer_id' => ['sometimes', 'nullable', 'uuid']])['reviewer_id'] ?? null;

        return new ContentItemResource($this->content->submit($ctx, $content, $this->versionId($request), is_string($reviewer) ? $reviewer : null));
    }

    public function approve(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): ContentItemResource
    {
        $comment = $request->validate(['comment' => ['sometimes', 'nullable', 'string', 'max:2000']])['comment'] ?? null;

        return new ContentItemResource($this->content->approve($ctx, $content, $this->versionId($request), is_string($comment) ? $comment : null));
    }

    public function requestChanges(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): ContentItemResource
    {
        $comment = (string) $request->validate(['comment' => ['required', 'string', 'min:1', 'max:2000']])['comment'];

        return new ContentItemResource($this->content->requestChanges($ctx, $content, $this->versionId($request), $comment));
    }

    public function schedule(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): ContentItemResource
    {
        /** @var array{version_id: string, publish_now?: bool, scheduled_local?: string|null, timezone?: string|null} $data */
        $data = $request->validate([
            'version_id' => ['required', 'uuid'],
            'publish_now' => ['sometimes', 'boolean'],
            'scheduled_local' => ['required_unless:publish_now,true', 'nullable', 'string', 'max:16'],
            'timezone' => ['required_unless:publish_now,true', 'nullable', 'string', 'max:64'],
        ]);

        return new ContentItemResource($this->publishing->schedule($ctx, $content, $data));
    }

    public function cancelSchedule(WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): ContentItemResource
    {
        return new ContentItemResource($this->publishing->cancel($ctx, $content));
    }

    public function retry(WorkspaceContext $ctx, Workspace $workspace, ContentItem $content, PublishingDestination $destination): ContentItemResource
    {
        return new ContentItemResource($this->publishing->retry($ctx, $content, $destination));
    }

    public function check(Workspace $workspace, ContentItem $content, PublishingDestination $destination): ContentItemResource
    {
        $this->publishing->check($destination);

        return new ContentItemResource($content->refresh());
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): Response
    {
        $this->content->delete($ctx, $content);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function bodyRules(): array
    {
        return [
            'text' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'media_asset_ids' => ['sometimes', 'array', 'max:10'],
            'media_asset_ids.*' => ['uuid', 'distinct'],
            'destinations' => ['sometimes', 'array', 'max:20'],
            'destinations.*.social_account_id' => ['required', 'uuid', 'distinct'],
            'destinations.*.text_override' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    private function versionId(Request $request): string
    {
        return (string) $request->validate(['version_id' => ['required', 'uuid']])['version_id'];
    }
}
