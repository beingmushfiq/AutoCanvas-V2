<?php

declare(strict_types=1);

namespace App\Modules\Growth\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $name
 * @property string|null $goal
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string $status
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class GrowthPlan extends Model
{
    use HasUuids;

    protected $table = 'growth_plans';

    protected $guarded = [];

    protected $attributes = ['status' => 'planning'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }
}
