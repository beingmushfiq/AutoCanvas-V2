<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use App\Modules\Media\Domain\MediaAsset;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $deliverable_id
 * @property int $number
 * @property string $media_asset_id
 * @property string|null $note
 * @property string|null $submitted_by
 * @property Carbon $submitted_at
 * @property-read MediaAsset $asset
 */
final class UgcRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'ugc_revisions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'number' => 'integer'];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
