<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * LinkedIn native hierarchy: Sponsored Account -> Campaign Group -> Campaign -> Creative.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $account_id
 * @property string $external_group_id
 * @property string $name
 * @property string $status
 * @property int|null $total_budget_minor
 * @property string $currency
 * @property array<string, mixed>|null $native_metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingCampaignGroup extends Model
{
    use HasUuids;

    protected $table = 'advertising_campaign_groups';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total_budget_minor' => 'integer',
            'native_metadata' => 'array',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_group_id,
            'name' => $this->name,
            'status' => $this->status,
            'daily_budget_minor' => $this->total_budget_minor,
            'native_metadata' => $this->native_metadata,
        ];
    }
}
