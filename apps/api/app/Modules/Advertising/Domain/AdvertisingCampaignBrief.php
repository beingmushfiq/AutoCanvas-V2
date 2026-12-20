<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Shared cross-platform campaign brief linking to independent native provider campaigns.
 * Overall status is `published` ONLY when every selected provider campaign succeeds.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $name
 * @property string $objective
 * @property string|null $description
 * @property string|null $target_audience
 * @property string|null $geo_market
 * @property string|null $offer
 * @property string|null $landing_page_url
 * @property string|null $primary_cta
 * @property string|null $conversion_goal
 * @property string $overall_status
 * @property list<string>|null $compatibility_warnings
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, AdvertisingCampaign> $campaigns
 */
final class AdvertisingCampaignBrief extends Model
{
    use HasUuids;

    protected $table = 'advertising_campaign_briefs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'compatibility_warnings' => 'array',
        ];
    }

    /** @return HasMany<AdvertisingCampaign, $this> */
    public function campaigns(): HasMany
    {
        return $this->hasMany(AdvertisingCampaign::class, 'brief_id');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'brand_id' => $this->brand_id,
            'name' => $this->name,
            'objective' => $this->objective,
            'description' => $this->description,
            'target_audience' => $this->target_audience,
            'geo_market' => $this->geo_market,
            'offer' => $this->offer,
            'landing_page_url' => $this->landing_page_url,
            'primary_cta' => $this->primary_cta,
            'conversion_goal' => $this->conversion_goal,
            'overall_status' => $this->overall_status,
            'compatibility_warnings' => $this->compatibility_warnings ?? [],
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function toDetailApi(): array
    {
        return $this->toApi() + [
            'campaigns' => $this->campaigns->map(fn (AdvertisingCampaign $c): array => $c->toApi())->values()->all(),
        ];
    }
}
