<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Role changes and removals. Enforces: no self-escalation, only owners manage the owner role,
 * and every workspace keeps at least one active owner.
 */
final class MembershipService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @param list<string> $roleKeys */
    public function changeRoles(WorkspaceContext $ctx, WorkspaceMembership $target, array $roleKeys): WorkspaceMembership
    {
        if ($target->id === $ctx->membership->id) {
            throw new ApiException('member.cannot_change_own_roles', 'You cannot change your own roles. Ask another owner or admin.', 403);
        }

        $roles = Role::query()->assignableIn($ctx->workspace)->whereIn('key', array_unique($roleKeys))->get();
        if ($roles->count() !== count(array_unique($roleKeys))) {
            throw new ApiException('member.unknown_role', 'One or more roles do not exist in this workspace.', 422, [
                'fields' => ['role_keys' => ['Choose roles from this workspace.']],
            ]);
        }

        $target->loadMissing('roles');
        $grantsOwner = $roles->contains('key', PermissionCatalog::OWNER);
        $hadOwner = $target->hasRole(PermissionCatalog::OWNER);

        if (($grantsOwner || $hadOwner) && ! $ctx->isOwner()) {
            throw new ApiException('member.owner_required', 'Only owners can grant or remove the owner role.', 403);
        }
        if ($hadOwner && ! $grantsOwner) {
            $this->assertNotLastOwner($target);
        }

        return DB::transaction(function () use ($ctx, $target, $roles): WorkspaceMembership {
            $before = $target->roleKeys();
            $target->roles()->sync($roles->pluck('id')->all());
            $target->load('roles.permissions');
            $this->audit->record('member.roles_changed', $ctx->workspace, $target, [
                'user_id' => $target->user_id,
                'from' => $before,
                'to' => $target->roleKeys(),
            ]);

            return $target;
        });
    }

    public function remove(WorkspaceContext $ctx, WorkspaceMembership $target): void
    {
        $leaving = $target->id === $ctx->membership->id;
        $target->loadMissing('roles');

        if (! $leaving && ! $ctx->can('team.manage')) {
            throw new ApiException('permission.denied', 'You do not have permission to remove members.', 403, ['permission' => 'team.manage']);
        }
        if ($target->hasRole(PermissionCatalog::OWNER)) {
            if (! $leaving && ! $ctx->isOwner()) {
                throw new ApiException('member.owner_required', 'Only owners can remove an owner.', 403);
            }
            $this->assertNotLastOwner($target);
        }

        DB::transaction(function () use ($ctx, $target, $leaving): void {
            $this->audit->record($leaving ? 'member.left' : 'member.removed', $ctx->workspace, $target, [
                'user_id' => $target->user_id,
                'roles' => $target->roleKeys(),
            ]);
            $target->delete();
        });
    }

    private function assertNotLastOwner(WorkspaceMembership $target): void
    {
        $owners = WorkspaceMembership::query()
            ->where('workspace_id', $target->workspace_id)
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('key', PermissionCatalog::OWNER))
            ->lockForUpdate()
            ->count();

        if ($owners <= 1) {
            throw new ApiException('member.last_owner', 'A workspace must keep at least one owner. Make someone else an owner first.', 409);
        }
    }
}
