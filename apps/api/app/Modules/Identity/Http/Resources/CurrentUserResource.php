<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class CurrentUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $memberships = app(WorkspaceAccess::class)->membershipsOf($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'locale' => $user->locale,
            'timezone' => $user->timezone,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'is_platform_operator' => $user->isPlatformOperator(),
            'preferences' => ['theme_mode' => $user->preference->theme_mode ?? 'system'],
            'memberships' => $memberships->map(fn (WorkspaceMembership $m): array => [
                'workspace_id' => $m->workspace_id,
                'workspace_name' => $m->workspace->name,
                'workspace_type' => $m->workspace->type->value,
                'role_keys' => $m->roleKeys(),
            ])->all(),
        ];
    }
}
