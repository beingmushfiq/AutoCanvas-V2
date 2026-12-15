<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use Carbon\CarbonImmutable;

/** A comment on one of the account's posts, as the network reports it. Text is untrusted. */
final readonly class InboxComment
{
    public function __construct(
        public string $externalId,
        public ?string $parentExternalId,
        public string $postExternalId,
        public ?string $postUrl,
        public ?string $postExcerpt,
        public string $authorName,
        public ?string $authorHandle,
        public string $text,
        public bool $fromAccount,
        public CarbonImmutable $createdAt,
    ) {}
}
