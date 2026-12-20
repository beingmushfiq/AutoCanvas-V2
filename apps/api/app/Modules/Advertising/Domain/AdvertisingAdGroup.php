<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $campaign_id
 * @property string|null $external_ad_group_id
 * @property string $name
 * @property string $status
 * @property int|null $daily_budget_minor
 * @property array<string, mixed>|null $native_metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingAdGroup extends Model
{
    use HasUuids;

    protected $table = 'advertising_ad_groups';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'daily_budget_minor' => 'integer',
            'native_metadata' => 'array',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_ad_group_id,
            'name' => $this->name,
            'status' => $this->status,
            'daily_budget_minor' => $this->daily_budget_minor,
            'native_metadata' => $this->native_metadata,
        ];
    }
}
