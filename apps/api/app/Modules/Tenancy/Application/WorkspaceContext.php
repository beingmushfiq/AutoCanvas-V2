<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;

/**
 * The workspace a request acts in and the caller's active membership. Resolved by the
 * ResolveWorkspace middleware from the route; never from a client-supplied header or body field.
 */
final class WorkspaceContext
{
    public function __construct(
        public readonly Workspace $workspace,
        public readonly WorkspaceMembership $membership,
        public readonly User $user,
    ) {}

    public function can(string $permission): bool
    {
        return in_array($permission, $this->membership->permissionKeys(), true);
    }

    /**
     * Brand IDs this member is restricted to. Empty array means workspace-wide access to all brands.
     *
     * @return list<string>
     */
    public function allowedBrandIds(): array
    {
        if ($this->isOwner()) {
            return [];
        }

        return $this->membership->brandIds();
    }

    public function canAccessBrand(?string $brandId): bool
    {
        $allowed = $this->allowedBrandIds();
        if ($allowed === [] || $brandId === null) {
            return true;
        }

        return in_array($brandId, $allowed, true);
    }

    public function isOwner(): bool
    {
        return $this->membership->hasRole(PermissionCatalog::OWNER);
    }

    public function mfaSatisfied(): bool
    {
        return WorkspaceAccess::mfaSatisfied($this->workspace, $this->membership, $this->user);
    }
}
