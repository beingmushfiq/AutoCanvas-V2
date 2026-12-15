<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Media\Application\MediaStorage;
use DateTimeInterface;

/** In-memory object storage for tests. "Uploads" are simulated with uploadAs(). */
final class FakeMediaStorage implements MediaStorage
{
    /** @var array<string, array{bytes: string, type: string}> */
    public array $objects = [];

    public bool $available = true;

    public function presignUpload(string $key, string $contentType, DateTimeInterface $expires): array
    {
        return ['url' => 'https://storage.test/upload/'.$key.'?expires='.$expires->getTimestamp(), 'headers' => ['Content-Type' => $contentType]];
    }

    public function temporaryUrl(string $key, DateTimeInterface $expires): string
    {
        return 'https://storage.test/'.$key.'?signature=test&expires='.$expires->getTimestamp();
    }

    public function size(string $key): ?int
    {
        return isset($this->objects[$key]) ? strlen($this->objects[$key]['bytes']) : null;
    }

    public function readHead(string $key, int $bytes): string
    {
        return substr($this->read($key), 0, $bytes);
    }

    public function read(string $key): string
    {
        return $this->objects[$key]['bytes'] ?? '';
    }

    public function put(string $key, string $contents, string $contentType): void
    {
        $this->objects[$key] = ['bytes' => $contents, 'type' => $contentType];
    }

    public function delete(array $keys): void
    {
        foreach ($keys as $key) {
            unset($this->objects[$key]);
        }
    }

    public function ping(): bool
    {
        return $this->available;
    }

    /** What the browser's PUT to the presigned URL would store. */
    public function uploadAs(string $key, string $bytes): void
    {
        $this->put($key, $bytes, 'application/octet-stream');
    }
}
