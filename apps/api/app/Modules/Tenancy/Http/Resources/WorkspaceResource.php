<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A workspace as seen by one member: includes that member's roles and permissions. */
final class WorkspaceResource extends JsonResource
{
    public function __construct(Workspace $workspace, private readonly WorkspaceMembership $membership, private readonly User $user)
    {
        parent::__construct($workspace);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->resource;
        $workspace->loadMissing('organization');

        return [
            'id' => $workspace->id,
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'type' => $workspace->type->value,
            'timezone' => $workspace->timezone,
            'locale' => $workspace->locale,
            'currency' => $workspace->currency,
            'mfa_required' => $workspace->mfa_required,
            'allow_self_approval' => $workspace->allow_self_approval,
            'organization' => $workspace->organization
                ? ['id' => $workspace->organization->id, 'name' => $workspace->organization->name]
                : null,
            'membership' => [
                'id' => $this->membership->id,
                'role_keys' => $this->membership->roleKeys(),
                'permissions' => $this->membership->permissionKeys(),
                'mfa_satisfied' => WorkspaceAccess::mfaSatisfied($workspace, $this->membership, $this->user),
            ],
        ];
    }
}
