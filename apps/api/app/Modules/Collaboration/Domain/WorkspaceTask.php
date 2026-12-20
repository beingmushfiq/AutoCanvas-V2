<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $title
 * @property string|null $description
 * @property string $status open|in_progress|done
 * @property string $priority low|normal|high
 * @property string|null $assigned_to
 * @property string|null $created_by
 * @property string|null $entity_type
 * @property string|null $entity_id
 * @property Carbon|null $due_at
 * @property Carbon $created_at
 * @property-read User|null $assignee
 */
final class WorkspaceTask extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'priority' => 'normal'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
