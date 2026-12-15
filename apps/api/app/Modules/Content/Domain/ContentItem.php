<?php

declare(strict_types=1);

namespace App\Modules\Content\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Collaboration\Domain\ContentComment;
use App\Modules\Publishing\Domain\PublishingDestination;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $brand_id
 * @property string $title
 * @property string $status
 * @property string|null $current_version_id
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ContentVersion|null $currentVersion
 * @property-read Brand $brand
 * @property-read Collection<int, ContentVersion> $versions
 * @property-read Collection<int, PublishingDestination> $destinations
 */
class ContentItem extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    protected $attributes = ['status' => ContentStatus::DRAFT];

    /** @return BelongsTo<ContentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'current_version_id');
    }

    /** @return HasMany<ContentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class);
    }

    /** @return HasMany<ContentComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(ContentComment::class);
    }

    /** @return HasMany<PublishingDestination, $this> */
    public function destinations(): HasMany
    {
        return $this->hasMany(PublishingDestination::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
