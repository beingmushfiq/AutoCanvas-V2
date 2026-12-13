<?php

declare(strict_types=1);

namespace App\Modules\Media\Http\Controllers;

use App\Modules\Media\Application\MediaLibrary;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Http\Resources\MediaAssetResource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MediaController
{
    public function __construct(private readonly MediaLibrary $library) {}

    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $filters = $request->validate([
            'brand_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', 'in:pending,processing,ready,rejected,failed'],
        ]);
        $page = $ctx->workspace->media()->with('renditions')
            ->when(isset($filters['brand_id']), fn ($q) => $q->where('brand_id', $filters['brand_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate(30);

        return new JsonResponse([
            'data' => MediaAssetResource::collection($page->items())->resolve($request),
            'meta' => [
                ...CursorPage::meta($page),
                'usage_bytes' => $this->library->usageBytes($ctx->workspace->id),
                'quota_bytes' => (int) config('media.workspace_quota_bytes'),
            ],
        ]);
    }

    public function startUpload(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        /** @var array{filename: string, content_type: string, size_bytes: int, brand_id?: string|null} $data */
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['required', 'string', 'in:'.implode(',', config('media.allowed_types'))],
            'size_bytes' => ['required', 'integer', 'min:1'],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $result = $this->library->startUpload($ctx, $data);

        return new JsonResponse([
            'data' => (new MediaAssetResource($result['asset']))->resolve($request),
            'upload' => $result['upload'],
        ], 201);
    }

    public function complete(Request $request, WorkspaceContext $ctx, Workspace $workspace, MediaAsset $media): JsonResponse
    {
        $asset = $this->library->complete($ctx, $media);

        return (new MediaAssetResource($asset->fresh(['renditions']) ?? $asset))->response()->setStatusCode(202);
    }

    public function show(Workspace $workspace, MediaAsset $media): MediaAssetResource
    {
        return new MediaAssetResource($media->load('renditions'));
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, MediaAsset $media): MediaAssetResource
    {
        $data = $request->validate([
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'rights_status' => ['sometimes', 'string', 'in:owned,licensed,unknown'],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        return new MediaAssetResource($this->library->update($ctx, $media, $data)->load('renditions'));
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, MediaAsset $media): Response
    {
        $this->library->delete($ctx, $media);

        return response()->noContent();
    }
}
