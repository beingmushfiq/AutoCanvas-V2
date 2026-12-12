<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Domain\Invitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invitation */
final class InvitationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Invitation $i */
        $i = $this->resource;

        return [
            'id' => $i->id,
            'email' => $i->email,
            'role_key' => $i->role->key,
            'invited_by' => $i->inviter?->name,
            'expires_at' => $i->expires_at->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
