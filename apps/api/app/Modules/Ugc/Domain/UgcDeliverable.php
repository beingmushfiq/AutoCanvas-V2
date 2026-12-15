<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $campaign_id
 * @property string $creator_id
 * @property string $title
 * @property string $status
 * @property string $content_class
 * @property string|null $disclosure
 * @property bool $is_testimonial
 * @property string|null $substantiation
 * @property string|null $current_revision_id
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $library_asset_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read UgcCreator $creator
 * @property-read UgcCampaign $campaign
 * @property-read UgcRevision|null $currentRevision
 * @property-read Collection<int, UgcRevision> $revisions
 */
final class UgcDeliverable extends Model
{
    use HasUuids;

    protected $table = 'ugc_deliverables';

    protected $guarded = [];

    protected $attributes = ['status' => 'submitted', 'is_testimonial' => false];

    protected function casts(): array
    {
        return ['is_testimonial' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<UgcCreator, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(UgcCreator::class);
    }

    /** @return BelongsTo<UgcCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UgcCampaign::class);
    }

    /** @return BelongsTo<UgcRevision, $this> */
    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(UgcRevision::class, 'current_revision_id');
    }

    /** @return HasMany<UgcRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(UgcRevision::class, 'deliverable_id')->orderBy('number');
    }
}
