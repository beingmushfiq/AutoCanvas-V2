<?php

declare(strict_types=1);

namespace App\Modules\Media\Application;

use DateTimeInterface;

/** Object storage for the private media library (ADR-0003: provider behind an adapter). */
interface MediaStorage
{
    /** @return array{url: string, headers: array<string, string>} */
    public function presignUpload(string $key, string $contentType, DateTimeInterface $expires): array;

    public function temporaryUrl(string $key, DateTimeInterface $expires): string;

    /** Size in bytes, or null when the object does not exist. */
    public function size(string $key): ?int;

    public function read(string $key): string;

    /** The first bytes of an object, for sniffing large files without loading them. */
    public function readHead(string $key, int $bytes): string;

    public function put(string $key, string $contents, string $contentType): void;

    /** @param list<string> $keys */
    public function delete(array $keys): void;

    /** Cheap availability probe for readiness checks. */
    public function ping(): bool;
}
