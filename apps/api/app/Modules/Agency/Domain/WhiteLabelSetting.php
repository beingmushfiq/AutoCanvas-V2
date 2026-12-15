<?php

declare(strict_types=1);

namespace App\Modules\Agency\Domain;

use App\Modules\Media\Domain\MediaAsset;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_name
 * @property string|null $logo_asset_id
 * @property string|null $accent_color
 * @property string|null $support_email
 * @property string|null $domain
 * @property string $domain_status none|pending|verified|failed
 * @property string|null $domain_token
 * @property string|null $domain_error
 * @property Carbon|null $domain_checked_at
 * @property Carbon|null $domain_verified_at
 * @property-read MediaAsset|null $logo
 */
final class WhiteLabelSetting extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['domain_status' => 'none'];

    protected function casts(): array
    {
        return ['domain_checked_at' => 'datetime', 'domain_verified_at' => 'datetime'];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_asset_id');
    }
}
