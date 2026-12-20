<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkspaceMembership */
final class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var WorkspaceMembership $m */
        $m = $this->resource;

        return [
            'id' => $m->id,
            'user' => [
                'id' => $m->user->id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'two_factor_enabled' => $m->user->hasTwoFactorEnabled(),
            ],
            'role_keys' => $m->roleKeys(),
            'brand_ids' => $m->brandIds(),
            'status' => $m->status->value,
            'joined_at' => $m->joined_at->toIso8601String(),
            'is_current_user' => $m->user_id === $request->user()?->getAuthIdentifier(),
        ];
    }
}
