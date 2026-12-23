<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Database\Eloquent\Collection;

final class WorkspaceAccess
{
    public function activeMembership(User $user, Workspace $workspace): ?WorkspaceMembership
    {
        return WorkspaceMembership::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active)
            ->with('roles.permissions')
            ->first();
    }

    /** @return Collection<int, WorkspaceMembership> active memberships with workspace and roles */
    public function membershipsOf(User $user): Collection
    {
        return WorkspaceMembership::query()
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active)
            ->with(['workspace.organization', 'roles.permissions'])
            ->get()
            ->sortBy(fn (WorkspaceMembership $m) => [$m->workspace->type->value === 'personal' ? 0 : 1, $m->workspace->name])
            ->values();
    }

    /**
     * Two-factor is required when the workspace demands it for everyone, or for owners and
     * admins of organization workspaces (docs/SECURITY.md §2).
     */
    public static function mfaSatisfied(Workspace $workspace, WorkspaceMembership $membership, User $user): bool
    {
        if ($user->hasTwoFactorEnabled()) {
            return true;
        }
        // A live demo sandbox (D-235) holds only fictional data, is guarded away from anything real
        // and is deleted within a day; its throwaway visitor can't set up two-factor.
        if ($workspace->isDemo()) {
            return true;
        }
        if ($workspace->mfa_required) {
            return false;
        }

        return ! ($workspace->isOrganization()
            && $membership->roles->whereIn('key', PermissionCatalog::PRIVILEGED_ROLES)->isNotEmpty());
    }
}
