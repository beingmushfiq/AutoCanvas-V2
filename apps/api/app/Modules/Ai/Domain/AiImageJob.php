<?php

declare(strict_types=1);

namespace App\Modules\Ai\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use App\Modules\Media\Domain\MediaAsset;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $brand_id
 * @property string|null $brand_profile_version_id
 * @property string|null $user_id
 * @property string|null $media_asset_id
 * @property string $provider_key
 * @property string $model
 * @property string $billing_route
 * @property string $prompt
 * @property string $size
 * @property string $status
 * @property bool $is_simulated
 * @property string $disclosure
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $reserved_credits
 * @property int $charged_credits
 * @property array<string, mixed>|null $usage
 * @property string $idempotency_key
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property-read Brand $brand
 * @property-read User|null $user
 * @property-read MediaAsset|null $mediaAsset
 */
final class AiImageJob extends Model
{
    use HasUuids;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $attributes = [
        'status' => self::QUEUED,
        'is_simulated' => false,
        'disclosure' => 'AI-generated image',
        'reserved_credits' => 0,
        'charged_credits' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_simulated' => 'boolean',
            'usage' => 'array',
            'reserved_credits' => 'integer',
            'charged_credits' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}
