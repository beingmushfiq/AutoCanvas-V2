<?php

declare(strict_types=1);

namespace App\Modules\Media\Application;

use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** MediaStorage on a Laravel filesystem disk (S3-compatible in every real environment). */
final class DiskMediaStorage implements MediaStorage
{
    public function __construct(private readonly string $disk) {}

    public function presignUpload(string $key, string $contentType, DateTimeInterface $expires): array
    {
        /** @var array{url: string, headers: array<string, string|list<string>>} $signed */
        $signed = $this->adapter()->temporaryUploadUrl($key, $expires, ['ContentType' => $contentType]);

        $headers = ['Content-Type' => $contentType];
        foreach ($signed['headers'] as $name => $value) {
            $headers[(string) $name] = is_array($value) ? implode(', ', $value) : $value;
        }
        unset($headers['Host']); // set by the browser

        return ['url' => $signed['url'], 'headers' => $headers];
    }

    public function temporaryUrl(string $key, DateTimeInterface $expires): string
    {
        return $this->adapter()->temporaryUrl($key, $expires);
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
        $this->adapter()->put($key, $contents, ['ContentType' => $contentType, 'visibility' => 'private']);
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
            $this->adapter()->exists('health-probe');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function adapter(): FilesystemAdapter
    {
        return Storage::disk($this->disk);
    }
}
