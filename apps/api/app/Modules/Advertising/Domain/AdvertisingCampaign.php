<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brief_id
 * @property string $account_id
 * @property string|null $campaign_group_id
 * @property string|null $brand_id
 * @property string $provider
 * @property string|null $external_campaign_id
 * @property string|null $idempotency_key
 * @property string $name
 * @property string $campaign_type
 * @property string $objective
 * @property string $status
 * @property string|null $provider_status
 * @property string $currency
 * @property int|null $daily_budget_minor
 * @property int|null $lifetime_budget_minor
 * @property list<string>|null $special_ad_categories
 * @property Carbon|null $start_at
 * @property Carbon|null $end_at
 * @property string|null $last_error
 * @property array<string, mixed>|null $native_metadata
 * @property Carbon|null $last_synced_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read AdvertisingAccount $account
 */
final class AdvertisingCampaign extends Model
{
    use HasUuids;

    protected $table = 'advertising_campaigns';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'daily_budget_minor' => 'integer',
            'lifetime_budget_minor' => 'integer',
            'special_ad_categories' => 'array',
            'native_metadata' => 'array',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AdvertisingAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(AdvertisingAccount::class, 'account_id');
    }

    /** @return HasMany<AdvertisingAdSet, $this> */
    public function adSets(): HasMany
    {
        return $this->hasMany(AdvertisingAdSet::class, 'campaign_id');
    }

    /** @return HasMany<AdvertisingAdGroup, $this> */
    public function adGroups(): HasMany
    {
        return $this->hasMany(AdvertisingAdGroup::class, 'campaign_id');
    }

    /** @return HasMany<AdvertisingAssetGroup, $this> */
    public function assetGroups(): HasMany
    {
        return $this->hasMany(AdvertisingAssetGroup::class, 'campaign_id');
    }

    /** @return BelongsTo<AdvertisingCampaignGroup, $this> */
    public function campaignGroup(): BelongsTo
    {
        return $this->belongsTo(AdvertisingCampaignGroup::class, 'campaign_group_id');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'brand_id' => $this->brand_id,
            'provider' => $this->provider,
            'external_campaign_id' => $this->external_campaign_id,
            'name' => $this->name,
            'campaign_type' => $this->campaign_type,
            'objective' => $this->objective,
            'status' => $this->status,
            'provider_status' => $this->provider_status,
            'currency' => $this->currency,
            'daily_budget_minor' => $this->daily_budget_minor,
            'lifetime_budget_minor' => $this->lifetime_budget_minor,
            'special_ad_categories' => $this->special_ad_categories ?? [],
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'native_metadata' => $this->native_metadata,
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function toDetailApi(): array
    {
        return $this->toApi() + [
            'ad_sets' => $this->adSets->map(fn (AdvertisingAdSet $r): array => $r->toApi())->values()->all(),
            'ad_groups' => $this->adGroups->map(fn (AdvertisingAdGroup $r): array => $r->toApi())->values()->all(),
            'asset_groups' => $this->assetGroups->map(fn (AdvertisingAssetGroup $r): array => $r->toApi())->values()->all(),
            'campaign_groups' => $this->campaignGroup !== null ? [$this->campaignGroup->toApi()] : [],
        ];
    }
}
