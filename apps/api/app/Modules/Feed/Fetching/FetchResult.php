<?php

declare(strict_types=1);

namespace App\Modules\Feed\Fetching;

final readonly class FetchResult
{
    public function __construct(
        public string $finalUrl,
        public int $status,
        public string $contentType,
        public string $body,
        public ?string $etag,
        public ?string $lastModified,
    ) {}

    public function notModified(): bool
    {
        return $this->status === 304;
    }
}
