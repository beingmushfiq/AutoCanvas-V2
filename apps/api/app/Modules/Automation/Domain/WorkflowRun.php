<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $workflow_id
 * @property string $workflow_version_id
 * @property string $trigger_type
 * @property string $event_key
 * @property array<string, mixed> $event
 * @property bool $dry_run
 * @property string $status queued|running|waiting|completed|blocked|failed|cancelled
 * @property string|null $summary
 * @property Carbon|null $resume_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read Workflow $workflow
 * @property-read WorkflowVersion $version
 * @property-read Collection<int, WorkflowStep> $steps
 */
final class WorkflowRun extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['event' => 'array', 'dry_run' => 'boolean', 'resume_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /** @return BelongsTo<WorkflowVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }

    /** @return HasMany<WorkflowStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('position');
    }
}
