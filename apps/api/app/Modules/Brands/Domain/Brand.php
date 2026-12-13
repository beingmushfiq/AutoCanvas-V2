<?php

declare(strict_types=1);

namespace App\Modules\Brands\Domain;

use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $website_url
 * @property string|null $category
 * @property string $primary_locale
 * @property string $timezone
 * @property string $status active|archived
 * @property string|null $approved_profile_version_id
 * @property string|null $logo_asset_id
 * @property Carbon $created_at
 * @property-read BrandProfileVersion|null $approvedProfile
 * @property-read BrandProfileVersion|null $draftProfile
 * @property-read MediaAsset|null $logo
 */
#[Fillable(['workspace_id', 'name', 'slug', 'description', 'website_url', 'category', 'primary_locale', 'timezone', 'status', 'logo_asset_id', 'created_by'])]
class Brand extends Model
{
    use HasUuids;

    protected $attributes = ['primary_locale' => 'en', 'timezone' => 'UTC', 'status' => 'active'];

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<BrandProfileVersion, $this> */
    public function profileVersions(): HasMany
    {
        return $this->hasMany(BrandProfileVersion::class);
    }

    /** @return BelongsTo<BrandProfileVersion, $this> */
    public function approvedProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfileVersion::class, 'approved_profile_version_id');
    }

    /** @return HasOne<BrandProfileVersion, $this> */
    public function draftProfile(): HasOne
    {
        return $this->hasOne(BrandProfileVersion::class)->where('status', BrandProfileVersion::DRAFT);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_asset_id');
    }
}
