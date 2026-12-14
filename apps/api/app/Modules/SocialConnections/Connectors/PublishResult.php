<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

final class PublishResult
{
    public const PUBLISHED = 'published';

    /** Accepted by the provider but not yet live; reconcile later. */
    public const PROCESSING = 'processing';

    public function __construct(
        public readonly string $status,
        public readonly string $providerPostId,
        public readonly ?string $url = null,
    ) {}
}
