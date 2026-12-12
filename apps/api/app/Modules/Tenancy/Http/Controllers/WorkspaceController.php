<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Http\Requests\WorkspaceStoreRequest;
use App\Modules\Tenancy\Http\Requests\WorkspaceUpdateRequest;
use App\Modules\Tenancy\Http\Resources\WorkspaceResource;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceController
{
    public function index(Request $request, WorkspaceAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse([
            'data' => $access->membershipsOf($user)
                ->map(fn (WorkspaceMembership $m) => (new WorkspaceResource($m->workspace, $m, $user))->resolve($request))
                ->all(),
        ]);
    }

    public function store(WorkspaceStoreRequest $request, WorkspaceProvisioner $provisioner, WorkspaceAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array{name: string, organization_name?: string|null, timezone?: string|null, locale?: string|null, currency?: string|null} $data */
        $data = $request->validated();
        $workspace = $provisioner->createOrganization($user, $data);
        $membership = $access->activeMembership($user, $workspace);

        return (new WorkspaceResource($workspace, $membership ?? throw new \LogicException('Owner membership missing'), $user))
            ->response()->setStatusCode(201);
    }

    public function show(WorkspaceContext $ctx): WorkspaceResource
    {
        return new WorkspaceResource($ctx->workspace, $ctx->membership, $ctx->user);
    }

    public function update(WorkspaceUpdateRequest $request, WorkspaceContext $ctx, AuditLog $audit): WorkspaceResource
    {
        $data = $request->validated();
        $workspace = $ctx->workspace;

        if (array_key_exists('mfa_required', $data) && (bool) $data['mfa_required'] !== $workspace->mfa_required) {
            if (! $workspace->isOrganization()) {
                throw new ApiException('workspace.mfa_requires_organization', 'Requiring two-factor for everyone is available for organization workspaces.', 422, [
                    'fields' => ['mfa_required' => ['Only organization workspaces can require two-factor.']],
                ]);
            }
            if ($data['mfa_required'] && ! $ctx->user->hasTwoFactorEnabled()) {
                throw new ApiException('mfa.required', 'Turn on two-factor authentication for yourself before requiring it for everyone.', 403);
            }
        }
        if (isset($data['currency']) && is_string($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }

        $before = $workspace->only(array_keys($data));
        $workspace->fill($data)->save();
        $changes = $workspace->getChanges();
        unset($changes['updated_at']);
        if ($changes !== []) {
            $audit->record('workspace.updated', $workspace, $workspace, [
                'changes' => array_map(fn ($key) => ['from' => $before[$key] ?? null, 'to' => $changes[$key]], array_combine(array_keys($changes), array_keys($changes))),
            ]);
        }

        return new WorkspaceResource($workspace, $ctx->membership, $ctx->user);
    }
}
