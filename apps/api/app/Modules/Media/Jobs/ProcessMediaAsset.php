<?php

declare(strict_types=1);

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Domain\MediaRendition;
use GdImage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Inspects an uploaded file's real bytes (never trusting the declared type or filename), records
 * its metadata and makes a thumbnail. Runs on the dedicated media queue.
 */
final class ProcessMediaAsset implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly string $assetId)
    {
        $this->onQueue('media');
    }

    public function uniqueId(): string
    {
        return $this->assetId;
    }

    public function handle(MediaStorage $storage): void
    {
        $asset = MediaAsset::query()->find($this->assetId);
        if (! $asset || $asset->status !== MediaAsset::PROCESSING) {
            return; // deleted meanwhile, or already handled (idempotent)
        }

        $size = $storage->size($asset->storage_key);
        if ($size === null) {
            $this->reject($asset, 'upload_missing');

            return;
        }
        $rules = (array) config('media.origins.'.$asset->origin, []);
        if ($size > (int) ($rules['max_bytes'] ?? config('media.max_bytes'))) {
            $this->reject($asset, 'file_too_large', $size);

            return;
        }

        // Non-image files allowed for this origin are checked by content sniffing, not processed.
        $headMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($storage->readHead($asset->storage_key, 8192)) ?: 'application/octet-stream';
        if (in_array($headMime, (array) ($rules['files'] ?? []), true)) {
            $asset->update(['status' => MediaAsset::READY, 'mime_type' => $headMime, 'size_bytes' => $size, 'failure_reason' => null]);

            return;
        }
        if ($size > (int) config('media.max_bytes')) {
            $this->reject($asset, 'file_too_large', $size);

            return;
        }

        $bytes = $storage->read($asset->storage_key);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        if (! in_array($mime, config('media.allowed_types'), true)) {
            $this->reject($asset, 'file_type_not_allowed', $size, $mime);

            return;
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            $this->reject($asset, 'unreadable_image', $size, $mime);

            return;
        }
        [$width, $height] = $info;
        if ($width * $height > (int) config('media.max_pixels')) {
            $this->reject($asset, 'image_too_large', $size, $mime);

            return;
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            $this->reject($asset, 'unreadable_image', $size, $mime);

            return;
        }
        $thumbnail = $this->thumbnail($image, $width, $height);

        $thumbKey = Str::beforeLast($asset->storage_key, '/').'/thumbnail.webp';
        $storage->put($thumbKey, $thumbnail['bytes'], 'image/webp');

        MediaRendition::query()->updateOrCreate(
            ['media_asset_id' => $asset->id, 'type' => 'thumbnail'],
            ['storage_key' => $thumbKey, 'mime_type' => 'image/webp', 'width' => $thumbnail['width'], 'height' => $thumbnail['height'], 'size_bytes' => strlen($thumbnail['bytes'])],
        );
        $asset->update([
            'status' => MediaAsset::READY,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
            'checksum_sha256' => hash('sha256', $bytes),
            'failure_reason' => null,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Media processing failed', ['asset_id' => $this->assetId, 'exception' => $e ? $e::class : null]);
        MediaAsset::query()->whereKey($this->assetId)->update(['status' => MediaAsset::FAILED, 'failure_reason' => 'processing_error']);
    }

    private function reject(MediaAsset $asset, string $reason, ?int $size = null, ?string $mime = null): void
    {
        $asset->update(array_filter([
            'status' => MediaAsset::REJECTED,
            'failure_reason' => $reason,
            'size_bytes' => $size,
            'mime_type' => $mime,
        ], fn ($v) => $v !== null));
    }

    /** @return array{bytes: string, width: int, height: int} */
    private function thumbnail(GdImage $image, int $width, int $height): array
    {
        $edge = (int) config('media.thumbnail_max_edge');
        $scale = min(1, $edge / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $thumb = imagecreatetruecolor($w, $h);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagewebp($thumb, null, 80);
        $bytes = (string) ob_get_clean();

        return ['bytes' => $bytes, 'width' => $w, 'height' => $h];
    }
}
