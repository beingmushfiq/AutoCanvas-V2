<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

final class DiscoveredAccount
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $displayName,
        public readonly ?string $username = null,
        public readonly ?string $avatarUrl = null,
    ) {}
}
