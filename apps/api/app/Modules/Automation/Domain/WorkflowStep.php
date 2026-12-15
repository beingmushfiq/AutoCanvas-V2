<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $workflow_run_id
 * @property int $position
 * @property string $action
 * @property array<string, mixed> $config
 * @property string $status pending|running|waiting_approval|completed|skipped|blocked|failed
 * @property string $idempotency_key
 * @property array<string, mixed>|null $decision
 * @property array<string, mixed>|null $output
 * @property string|null $error
 * @property int $credits
 * @property string|null $approved_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $lease_until
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property-read WorkflowRun $run
 * @property-read User|null $approver
 */
final class WorkflowStep extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['status' => 'pending', 'credits' => 0];

    protected function casts(): array
    {
        return [
            'config' => 'array', 'decision' => 'array', 'output' => 'array', 'credits' => 'integer',
            'decided_at' => 'datetime', 'lease_until' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WorkflowRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(WorkflowRun::class, 'workflow_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
