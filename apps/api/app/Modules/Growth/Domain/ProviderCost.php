<?php

declare(strict_types=1);

namespace App\Modules\Growth\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $service
 * @property string $provider
 * @property string $item
 * @property int $quantity
 * @property int $unit_cost_micros
 * @property string $currency
 * @property bool $estimated
 * @property bool $simulated
 * @property string $source_type
 * @property string $source_id
 * @property Carbon $occurred_at
 */
final class ProviderCost extends Model
{
    use HasUuids;

    protected $table = 'provider_cost_entries';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_cost_micros' => 'integer', 'estimated' => 'boolean', 'simulated' => 'boolean', 'occurred_at' => 'datetime'];
    }
}
