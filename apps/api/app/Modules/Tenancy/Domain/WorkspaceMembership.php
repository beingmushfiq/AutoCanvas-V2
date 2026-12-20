<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property MembershipStatus $status
 * @property Carbon $joined_at
 * @property-read Workspace $workspace
 * @property-read User $user
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, Brand> $brands
 */
#[Fillable(['workspace_id', 'user_id', 'status', 'joined_at'])]
class WorkspaceMembership extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['status' => MembershipStatus::class, 'joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles', 'membership_id');
    }

    /**
     * Optional brand scope restrictions. Empty means the member can access all brands in the workspace.
     *
     * @return BelongsToMany<Brand, $this>
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'membership_brand_scopes', 'workspace_membership_id', 'brand_id');
    }

    /** @return list<string> */
    public function brandIds(): array
    {
        $this->loadMissing('brands');

        return array_values($this->brands->pluck('id')->map(fn ($id): string => (string) $id)->sort()->all());
    }

    /** @return list<string> */
    public function roleKeys(): array
    {
        return array_values($this->roles->sortByDesc('rank')->map(fn (Role $role): string => $role->key)->all());
    }

    public function hasRole(string $key): bool
    {
        return $this->roles->contains('key', $key);
    }

    /** @return list<string> sorted, unique permission keys from all roles */
    public function permissionKeys(): array
    {
        $this->loadMissing('roles.permissions');

        return array_values($this->roles
            ->flatMap(fn (Role $role) => $role->permissions->map(fn (Permission $p): string => $p->key))
            ->unique()->sort()->all());
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
