<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property string|null $recipe
 * @property string $status draft|active|paused
 * @property string $mode assistant|copilot|autopilot
 * @property string|null $current_version_id
 * @property string|null $created_by
 * @property string|null $activated_by
 * @property list<string>|null $activated_permissions
 * @property Carbon|null $activated_at
 * @property Carbon|null $next_run_at
 * @property string|null $webhook_secret_encrypted
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read WorkflowVersion|null $currentVersion
 */
final class Workflow extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['webhook_secret_encrypted'];

    protected $attributes = ['status' => 'draft', 'mode' => 'assistant'];

    protected function casts(): array
    {
        return ['activated_permissions' => 'array', 'activated_at' => 'datetime', 'next_run_at' => 'datetime'];
    }

    /** @return BelongsTo<WorkflowVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'current_version_id');
    }

    /** @return HasMany<WorkflowVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class);
    }

    /** @return HasMany<WorkflowRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(WorkflowRun::class);
    }
}
