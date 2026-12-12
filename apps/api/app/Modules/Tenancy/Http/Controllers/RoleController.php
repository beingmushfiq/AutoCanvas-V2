<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Http\Resources\RoleResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class RoleController
{
    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        return RoleResource::collection(
            Role::query()->assignableIn($ctx->workspace)->with('permissions')->orderByDesc('rank')->orderBy('name')->get(),
        );
    }
}
