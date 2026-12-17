<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $title
 * @property Carbon|null $due_on
 * @property string $status
 * @property Carbon|null $done_at
 * @property int $position
 */
final class WebsiteMilestone extends Model
{
    use HasUuids;

    protected $table = 'website_milestones';

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'position' => 0];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'position' => 'integer'];
    }
}
