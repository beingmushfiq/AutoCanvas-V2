<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Paid advertising creative explicitly distinguishing independent/dark ads
 * from promoted existing organic posts.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $campaign_id
 * @property string|null $source_content_id
 * @property string|null $media_asset_id
 * @property string $provider
 * @property string $origin
 * @property string $format
 * @property string $headline
 * @property string|null $primary_text
 * @property string|null $description
 * @property string|null $cta
 * @property string|null $destination_url
 * @property string|null $aspect_ratio
 * @property string $validation_status
 * @property list<string>|null $validation_errors
 * @property list<string>|null $validation_warnings
 * @property array<string, mixed>|null $native_metadata
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingCreative extends Model
{
    use HasUuids;

    public const ORIGIN_DARK_AD = 'independent_dark_ad';

    public const ORIGIN_PROMOTED_POST = 'promoted_organic_post';

    protected $table = 'advertising_creatives';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'validation_errors' => 'array',
            'validation_warnings' => 'array',
            'native_metadata' => 'array',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'campaign_id' => $this->campaign_id,
            'source_content_id' => $this->source_content_id,
            'media_asset_id' => $this->media_asset_id,
            'provider' => $this->provider,
            'origin' => $this->origin,
            'format' => $this->format,
            'headline' => $this->headline,
            'primary_text' => $this->primary_text,
            'description' => $this->description,
            'cta' => $this->cta,
            'destination_url' => $this->destination_url,
            'aspect_ratio' => $this->aspect_ratio,
            'validation_status' => $this->validation_status,
            'validation_errors' => $this->validation_errors ?? [],
            'validation_warnings' => $this->validation_warnings ?? [],
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
