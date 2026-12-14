<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

final class PublishRequest
{
    /** @param list<array{url: string, mime_type: string, alt_text: string|null}> $media */
    public function __construct(
        public readonly string $providerAccountId,
        public readonly string $text,
        public readonly array $media,
        // Stable for every attempt of one destination, so the provider can deduplicate.
        public readonly string $idempotencyKey,
    ) {}
}
