<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Application\MembershipService;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Http\Requests\MemberUpdateRequest;
use App\Modules\Tenancy\Http\Resources\MemberResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class MemberController
{
    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        $members = $ctx->workspace->memberships()->with(['user', 'roles'])->get()
            ->sortBy(fn (WorkspaceMembership $m) => [-(int) $m->roles->max('rank'), $m->user->name])->values();

        return MemberResource::collection($members);
    }

    public function update(MemberUpdateRequest $request, WorkspaceContext $ctx, Workspace $workspace, WorkspaceMembership $membership, MembershipService $service): MemberResource
    {
        /** @var list<string> $roleKeys */
        $roleKeys = $request->validated('role_keys');

        return new MemberResource($service->changeRoles($ctx, $membership->load('user'), $roleKeys));
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, WorkspaceMembership $membership, MembershipService $service): Response
    {
        $service->remove($ctx, $membership);

        return response()->noContent();
    }
}
