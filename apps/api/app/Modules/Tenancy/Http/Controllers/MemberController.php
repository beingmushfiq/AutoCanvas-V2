<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Tenancy\Application\MembershipService;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Http\Requests\MemberUpdateRequest;
use App\Modules\Tenancy\Http\Resources\MemberResource;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class MemberController
{
    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        $members = $ctx->workspace->memberships()->with(['user', 'roles', 'brands'])->get()
            ->sortBy(fn (WorkspaceMembership $m) => [-(int) $m->roles->max('rank'), $m->user->name])->values();

        return MemberResource::collection($members);
    }

    public function update(MemberUpdateRequest $request, WorkspaceContext $ctx, Workspace $workspace, WorkspaceMembership $membership, MembershipService $service): MemberResource
    {
        /** @var list<string> $roleKeys */
        $roleKeys = $request->validated('role_keys');

        $updated = $service->changeRoles($ctx, $membership->load('user'), $roleKeys);
        if ($request->has('brand_ids')) {
            /** @var list<string> $brandIds */
            $brandIds = $request->validated('brand_ids') ?? [];
            $valid = Brand::query()->where('workspace_id', $workspace->id)->whereIn('id', $brandIds)->pluck('id')->all();
            if (count($valid) !== count($brandIds)) {
                throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['brand_ids' => ['Choose brands in this workspace.']]]);
            }
            $updated->brands()->sync($valid);
        }

        return new MemberResource($updated->load(['user', 'roles', 'brands']));
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, WorkspaceMembership $membership, MembershipService $service): Response
    {
        $service->remove($ctx, $membership);

        return response()->noContent();
    }
}
