<?php

declare(strict_types=1);

namespace App\Modules\Media\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A file in the private media library. The storage key is opaque and tenant-prefixed; the
 * user's filename is display-only.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string|null $uploaded_by
 * @property string $storage_key
 * @property string $filename
 * @property string $declared_mime
 * @property string|null $mime_type
 * @property int $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property string|null $checksum_sha256
 * @property string|null $alt_text
 * @property string $rights_status
 * @property string $origin library | ugc | evidence
 * @property string|null $ugc_deliverable_id
 * @property string|null $content_class
 * @property string|null $disclosure
 * @property string $status
 * @property string|null $failure_reason
 * @property Carbon $created_at
 * @property-read Collection<int, MediaRendition> $renditions
 */
class MediaAsset extends Model
{
    use HasUuids, SoftDeletes;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const REJECTED = 'rejected';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $attributes = ['rights_status' => 'owned', 'status' => self::PENDING];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    public static function keyFor(string $workspaceId, string $assetId): string
    {
        return "workspaces/{$workspaceId}/media/{$assetId}/original";
    }

    /** @return HasMany<MediaRendition, $this> */
    public function renditions(): HasMany
    {
        return $this->hasMany(MediaRendition::class);
    }

    public function thumbnail(): ?MediaRendition
    {
        return $this->renditions->firstWhere('type', 'thumbnail');
    }
}
