<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Application\PermissionCatalog;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Permission;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Http\Resources\RoleResource;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RoleController
{
    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        return RoleResource::collection(
            Role::query()->assignableIn($ctx->workspace)->with('permissions')->orderByDesc('rank')->orderBy('name')->get(),
        );
    }

    public function store(Request $request, WorkspaceContext $ctx, AuditLog $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'permissions' => ['required', 'array', 'min:1', 'max:50'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(PermissionCatalog::PERMISSIONS))],
        ]);
        /** @var list<string> $perms */
        $perms = $data['permissions'];
        $this->assertCanGrant($ctx, $perms);

        $baseKey = 'custom_'.Str::slug((string) $data['name'], '_');
        $key = mb_substr($baseKey, 0, 50);
        if (Role::query()->assignableIn($ctx->workspace)->where('key', $key)->exists()) {
            $key = mb_substr($baseKey, 0, 40).'_'.Str::lower(Str::random(6));
        }

        $role = DB::transaction(function () use ($ctx, $data, $key, $perms): Role {
            $role = Role::query()->forceCreate([
                'id' => (string) Str::uuid7(),
                'workspace_id' => $ctx->workspace->id,
                'key' => $key,
                'name' => $data['name'],
                'description' => (string) ($data['description'] ?? ''),
                'is_system' => false,
                'rank' => 30,
            ]);
            $ids = Permission::query()->whereIn('key', $perms)->pluck('id')->all();
            $role->permissions()->sync($ids);

            return $role;
        });

        $audit->record('role.created', $ctx->workspace, $role, ['key' => $role->key, 'permissions' => $perms]);

        return (new RoleResource($role->load('permissions')))->response()->setStatusCode(201);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $roleKey, AuditLog $audit): RoleResource
    {
        $role = $this->findCustomRole($workspace, $roleKey);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:60'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'permissions' => ['sometimes', 'array', 'min:1', 'max:50'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(PermissionCatalog::PERMISSIONS))],
        ]);
        if (isset($data['permissions'])) {
            /** @var list<string> $perms */
            $perms = $data['permissions'];
            $this->assertCanGrant($ctx, $perms);
            $ids = Permission::query()->whereIn('key', $perms)->pluck('id')->all();
            $role->permissions()->sync($ids);
        }
        $role->forceFill(array_intersect_key($data, array_flip(['name', 'description'])))->save();
        $audit->record('role.updated', $workspace, $role, ['key' => $role->key]);

        return new RoleResource($role->refresh()->load('permissions'));
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, string $roleKey, AuditLog $audit): Response
    {
        $role = $this->findCustomRole($workspace, $roleKey);
        if (DB::table('membership_roles')->where('role_id', $role->id)->exists()) {
            throw new ApiException('role.in_use', 'Reassign members using this role before deleting it.', 409);
        }
        $audit->record('role.deleted', $workspace, $role, ['key' => $role->key]);
        $role->delete();

        return response()->noContent();
    }

    private function findCustomRole(Workspace $workspace, string $roleKey): Role
    {
        $role = Role::query()->where('workspace_id', $workspace->id)->where('key', $roleKey)->where('is_system', false)->first();
        if ($role === null) {
            throw new ApiException('not_found', 'Not found.', 404);
        }

        return $role;
    }

    /** @param list<string> $permissions */
    private function assertCanGrant(WorkspaceContext $ctx, array $permissions): void
    {
        if ($ctx->isOwner()) {
            return;
        }
        foreach ($permissions as $permission) {
            if (! $ctx->can($permission)) {
                throw new ApiException('permission.denied', "You can't grant a permission you don't hold ({$permission}).", 403);
            }
        }
    }
}
