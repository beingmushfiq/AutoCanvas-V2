<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Agency\Application\WhiteLabelService;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Features\RequireFeature;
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
        $workspace->loadMissing(['organization', 'parent']);
        $entitlements = app(Entitlements::class);

        return [
            'id' => $workspace->id,
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'type' => $workspace->type->value,
            'timezone' => $workspace->timezone,
            'locale' => $workspace->locale,
            'currency' => $workspace->currency,
            'mfa_required' => $workspace->mfa_required,
            // A live demo sandbox (D-235): when it will be deleted. Null for every real workspace.
            'demo' => $workspace->demo_expires_at === null ? null : ['expires_at' => $workspace->demo_expires_at->toIso8601String()],
            'allow_self_approval' => $workspace->allow_self_approval,
            'organization' => $workspace->organization
                ? ['id' => $workspace->organization->id, 'name' => $workspace->organization->name]
                : null,
            'agency' => $workspace->parent ? ['id' => $workspace->parent->id, 'name' => $workspace->parent->name] : null,
            'plan' => ['key' => $entitlements->planKey($workspace), 'name' => $entitlements->planName($workspace)],
            'branding' => app(WhiteLabelService::class)->brandingFor($workspace),
            'features' => RequireFeature::all(),
            'membership' => [
                'id' => $this->membership->id,
                'role_keys' => $this->membership->roleKeys(),
                'permissions' => $this->membership->permissionKeys(),
                'mfa_satisfied' => WorkspaceAccess::mfaSatisfied($workspace, $this->membership, $this->user),
            ],
        ];
    }
}
