<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $scope
 * @property string $scope_id
 * @property string $currency
 * @property int|null $max_daily_spend_minor
 * @property int|null $max_lifetime_spend_minor
 * @property int|null $max_monthly_spend_minor
 * @property int $max_budget_increase_pct
 * @property int $warning_threshold_pct
 * @property bool $auto_pause_enabled
 * @property int $autonomy_level
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingBudgetPolicy extends Model
{
    use HasUuids;

    protected $table = 'advertising_budget_policies';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'max_daily_spend_minor' => 'integer',
            'max_lifetime_spend_minor' => 'integer',
            'max_monthly_spend_minor' => 'integer',
            'max_budget_increase_pct' => 'integer',
            'warning_threshold_pct' => 'integer',
            'auto_pause_enabled' => 'boolean',
            'autonomy_level' => 'integer',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'scope' => $this->scope,
            'scope_id' => $this->scope_id,
            'currency' => $this->currency,
            'max_daily_spend_minor' => $this->max_daily_spend_minor,
            'max_lifetime_spend_minor' => $this->max_lifetime_spend_minor,
            'max_monthly_spend_minor' => $this->max_monthly_spend_minor,
            'max_budget_increase_pct' => $this->max_budget_increase_pct,
            'warning_threshold_pct' => $this->warning_threshold_pct,
            'auto_pause_enabled' => $this->auto_pause_enabled,
            'autonomy_level' => $this->autonomy_level,
        ];
    }
}
