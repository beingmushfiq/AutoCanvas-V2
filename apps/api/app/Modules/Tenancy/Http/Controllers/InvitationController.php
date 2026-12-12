<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Application\InvitationService;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Http\Requests\InvitationStoreRequest;
use App\Modules\Tenancy\Http\Resources\InvitationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class InvitationController
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        return InvitationResource::collection(
            $ctx->workspace->invitations()->pending()->with(['role', 'inviter'])->latest()->get(),
        );
    }

    public function store(InvitationStoreRequest $request, WorkspaceContext $ctx): JsonResponse
    {
        $invitation = $this->invitations->invite($ctx, (string) $request->validated('email'), (string) $request->validated('role_key'));

        return (new InvitationResource($invitation))->response()->setStatusCode(201);
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, Invitation $invitation): Response
    {
        $this->invitations->revoke($ctx, $invitation);

        return response()->noContent();
    }
}
