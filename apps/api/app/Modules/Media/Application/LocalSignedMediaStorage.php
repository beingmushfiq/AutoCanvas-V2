<?php

declare(strict_types=1);

namespace App\Modules\Media\Application;

use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Local private-disk MediaStorage using Laravel temporarySignedRoute URLs.
 * Used for native local development (e.g. Laragon) without Docker or SeaweedFS.
 * Staging and production continue using DiskMediaStorage with S3-compatible storage.
 */
final class LocalSignedMediaStorage implements MediaStorage
{
    public function __construct(private readonly string $disk) {}

    public function presignUpload(string $key, string $contentType, DateTimeInterface $expires): array
    {
        $url = URL::temporarySignedRoute('media.signed.upload', $expires, ['key' => $key]);

        return [
            'url' => $url,
            'headers' => ['Content-Type' => $contentType],
        ];
    }

    public function temporaryUrl(string $key, DateTimeInterface $expires): string
    {
        return URL::temporarySignedRoute('media.signed.download', $expires, ['key' => $key]);
    }

    public function size(string $key): ?int
    {
        try {
            return $this->adapter()->exists($key) ? $this->adapter()->size($key) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function read(string $key): string
    {
        return (string) $this->adapter()->get($key);
    }

    public function readHead(string $key, int $bytes): string
    {
        $stream = $this->adapter()->readStream($key);
        if (! is_resource($stream)) {
            return '';
        }
        $head = (string) fread($stream, max(1, $bytes));
        fclose($stream);

        return $head;
    }

    public function put(string $key, string $contents, string $contentType): void
    {
        $this->adapter()->put($key, $contents, ['visibility' => 'private']);
    }

    public function delete(array $keys): void
    {
        if ($keys !== []) {
            $this->adapter()->delete($keys);
        }
    }

    public function ping(): bool
    {
        try {
            $probeKey = '.health-probe';
            $disk = $this->adapter();
            $disk->put($probeKey, 'ok');
            $ok = $disk->exists($probeKey);
            $disk->delete($probeKey);

            return $ok;
        } catch (Throwable) {
            return false;
        }
    }

    private function adapter(): FilesystemAdapter
    {
        return Storage::disk($this->disk);
    }
}
