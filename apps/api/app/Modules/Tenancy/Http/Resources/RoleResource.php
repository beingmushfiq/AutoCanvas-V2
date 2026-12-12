<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Domain\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Role */
final class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Role $r */
        $r = $this->resource;

        return [
            'key' => $r->key,
            'name' => $r->name,
            'description' => $r->description,
            'is_system' => $r->is_system,
            'permissions' => $r->permissions->pluck('key')->sort()->values()->all(),
        ];
    }
}
