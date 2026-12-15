<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $social_account_id
 * @property string|null $publishing_destination_id
 * @property string $scope_key
 * @property string $metric_key
 * @property string $granularity
 * @property string $period_key
 * @property Carbon|null $period_start
 * @property int $value
 * @property bool $is_simulated
 * @property string $definition_version
 * @property Carbon $captured_at
 */
final class MetricObservation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'value' => 'integer', 'is_simulated' => 'boolean', 'captured_at' => 'datetime'];
    }
}
