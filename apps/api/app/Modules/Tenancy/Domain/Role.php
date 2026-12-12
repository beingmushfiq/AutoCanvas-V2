<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string|null $workspace_id null for system roles
 * @property string $key
 * @property string $name
 * @property string $description
 * @property bool $is_system
 * @property int $rank
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'rank' => 'integer'];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    /**
     * Roles assignable in a workspace: system roles plus that workspace's own roles.
     *
     * @param  Builder<Role>  $query
     */
    public function scopeAssignableIn(Builder $query, Workspace $workspace): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('workspace_id')->orWhere('workspace_id', $workspace->id));
    }
}
