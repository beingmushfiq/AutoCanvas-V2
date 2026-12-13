<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Controllers;

use App\Modules\Brands\Application\BrandService;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Brands\Http\Requests\BrandRequest;
use App\Modules\Brands\Http\Requests\ProfileDraftRequest;
use App\Modules\Brands\Http\Resources\BrandResource;
use App\Modules\Brands\Http\Resources\ProfileVersionResource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class BrandController
{
    public function __construct(private readonly BrandService $brands) {}

    public function index(Request $request, WorkspaceContext $ctx): AnonymousResourceCollection
    {
        $status = $request->query('status') === 'archived' ? 'archived' : 'active';

        return BrandResource::collection(
            $ctx->workspace->brands()->where('status', $status)->orderBy('name')->get(),
        );
    }

    public function store(BrandRequest $request, WorkspaceContext $ctx): JsonResponse
    {
        return (new BrandResource($this->brands->create($ctx, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Workspace $workspace, Brand $brand): BrandResource
    {
        return new BrandResource($brand);
    }

    public function update(BrandRequest $request, WorkspaceContext $ctx, Workspace $workspace, Brand $brand): BrandResource
    {
        return new BrandResource($this->brands->update($ctx, $brand, $request->validated()));
    }

    public function versions(Workspace $workspace, Brand $brand): AnonymousResourceCollection
    {
        return ProfileVersionResource::collection(
            $brand->profileVersions()->with(['creator', 'approver'])->orderByDesc('version')->get(),
        );
    }

    public function saveDraft(ProfileDraftRequest $request, WorkspaceContext $ctx, Workspace $workspace, Brand $brand): JsonResponse
    {
        /** @var array<string, mixed> $profile */
        $profile = $request->validated('profile');
        $summary = $request->validated('change_summary');

        $draft = $this->brands->saveDraft($ctx, $brand, (int) $request->validated('revision'), $profile, is_string($summary) ? $summary : null);

        // Always 200 (contract), even when this save started a new draft version.
        return (new ProfileVersionResource($draft))->response()->setStatusCode(200);
    }

    public function approveDraft(Request $request, WorkspaceContext $ctx, Workspace $workspace, Brand $brand): ProfileVersionResource
    {
        $revision = $request->validate(['revision' => ['required', 'integer', 'min:1']])['revision'];

        return new ProfileVersionResource($this->brands->approveDraft($ctx, $brand, (int) $revision));
    }

    public function discardDraft(WorkspaceContext $ctx, Workspace $workspace, Brand $brand): Response
    {
        $this->brands->discardDraft($ctx, $brand);

        return response()->noContent();
    }
}
