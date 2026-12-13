<?php

declare(strict_types=1);

namespace App\Modules\Media\Http\Resources;

use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MediaAsset */
final class MediaAssetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MediaAsset $a */
        $a = $this->resource;
        $urls = ['original' => null, 'thumbnail' => null, 'expires_at' => null];

        if ($a->status === MediaAsset::READY) {
            // Signed for this response only; the bucket itself is private.
            $storage = app(MediaStorage::class);
            $expires = now()->addMinutes((int) config('media.download_url_ttl_minutes'));
            $thumb = $a->thumbnail();
            $urls = [
                'original' => $storage->temporaryUrl($a->storage_key, $expires),
                'thumbnail' => $thumb ? $storage->temporaryUrl($thumb->storage_key, $expires) : null,
                'expires_at' => $expires->toIso8601String(),
            ];
        }

        return [
            'id' => $a->id,
            'brand_id' => $a->brand_id,
            'filename' => $a->filename,
            'mime_type' => $a->mime_type,
            'size_bytes' => $a->size_bytes,
            'width' => $a->width,
            'height' => $a->height,
            'alt_text' => $a->alt_text,
            'rights_status' => $a->rights_status,
            'status' => $a->status,
            'failure_reason' => $a->failure_reason,
            'urls' => $urls,
            'created_at' => $a->created_at->toIso8601String(),
        ];
    }
}
