<?php

declare(strict_types=1);

namespace App\Modules\Media\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $media_asset_id
 * @property string $type
 * @property string $storage_key
 * @property string $mime_type
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 */
class MediaRendition extends Model
{
    use HasUuids;

    protected $guarded = [];
}
