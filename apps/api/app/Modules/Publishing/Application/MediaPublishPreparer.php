<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Application;

use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Domain\MediaRendition;
use GdImage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes a metadata-free copy of each image before it leaves AutoCanvas (closes D-056): JPEG, PNG
 * and WebP are re-encoded, which drops EXIF including GPS location. GIF has no EXIF and is
 * passed through so animation survives.
 */
final class MediaPublishPreparer
{
    public function __construct(private readonly MediaStorage $storage) {}

    /**
     * @param  list<string>  $assetIds
     * @return list<array{url: string, mime_type: string, alt_text: string|null}>
     */
    public function prepare(array $assetIds): array
    {
        $prepared = [];
        foreach ($assetIds as $id) {
            $asset = MediaAsset::query()->with('renditions')->findOrFail($id);
            $mime = (string) $asset->mime_type;
            $key = $mime === 'image/gif' ? $asset->storage_key : $this->cleanCopy($asset, $mime);
            $prepared[] = [
                'url' => $this->storage->temporaryUrl($key, now()->addHour()),
                'mime_type' => $mime,
                'alt_text' => $asset->alt_text,
            ];
        }

        return $prepared;
    }

    private function cleanCopy(MediaAsset $asset, string $mime): string
    {
        $existing = $asset->renditions->firstWhere('type', 'publish');
        if ($existing instanceof MediaRendition) {
            return $existing->storage_key;
        }

        $image = @imagecreatefromstring($this->storage->read($asset->storage_key));
        if (! $image instanceof GdImage) {
            throw new RuntimeException('Image could not be prepared for publishing.');
        }
        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, 90),
            default => imagejpeg($image, null, 90),
        };
        $bytes = (string) ob_get_clean();

        $extension = ['image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? 'jpg';
        $key = Str::beforeLast($asset->storage_key, '/')."/publish.{$extension}";
        $this->storage->put($key, $bytes, $mime);
        MediaRendition::query()->create([
            'media_asset_id' => $asset->id, 'type' => 'publish', 'storage_key' => $key, 'mime_type' => $mime,
            'width' => imagesx($image), 'height' => imagesy($image), 'size_bytes' => strlen($bytes),
        ]);

        return $key;
    }
}
