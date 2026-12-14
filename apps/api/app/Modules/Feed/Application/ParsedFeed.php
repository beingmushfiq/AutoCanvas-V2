<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

final readonly class ParsedFeed
{
    /** @param list<FeedEntry> $entries */
    public function __construct(public string $title, public ?string $siteUrl, public array $entries) {}
}
