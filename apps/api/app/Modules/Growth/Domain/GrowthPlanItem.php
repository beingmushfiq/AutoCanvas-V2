<?php

declare(strict_types=1);

namespace App\Modules\Growth\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $plan_id
 * @property string $service
 * @property string $ref_id
 * @property string|null $note
 * @property int $position
 * @property Carbon $created_at
 */
final class GrowthPlanItem extends Model
{
    use HasUuids;

    protected $table = 'growth_plan_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
