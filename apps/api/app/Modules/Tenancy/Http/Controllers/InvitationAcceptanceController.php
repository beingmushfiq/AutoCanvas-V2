<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\InvitationService;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Http\Requests\InvitationTokenRequest;
use App\Modules\Tenancy\Http\Resources\WorkspaceResource;
use Illuminate\Http\JsonResponse;

final class InvitationAcceptanceController
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function lookup(InvitationTokenRequest $request): JsonResponse
    {
        $invitation = $this->invitations->findPending((string) $request->validated('token'));

        return new JsonResponse(['data' => [
            'workspace_name' => $invitation->workspace->name,
            'inviter_name' => $invitation->inviter?->name,
            'email' => $invitation->email,
            'role_key' => $invitation->role->key,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]]);
    }

    public function accept(InvitationTokenRequest $request, WorkspaceAccess $access): WorkspaceResource
    {
        /** @var User $user */
        $user = $request->user();
        $workspace = $this->invitations->accept($user, (string) $request->validated('token'));
        $membership = $access->activeMembership($user, $workspace) ?? throw new \LogicException('Membership missing after acceptance');

        return new WorkspaceResource($workspace, $membership, $user);
    }
}
