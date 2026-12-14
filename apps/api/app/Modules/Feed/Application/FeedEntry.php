<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use Illuminate\Support\Carbon;

/** One normalized item from any source, before storage. Text is plain, never HTML. */
final readonly class FeedEntry
{
    /**
     * @param  list<string>  $topics
     * @param  list<array{key: string, value: int|float, captured_at: string, definition: string}>  $metrics
     * @param  list<string>  $fieldsCollected
     */
    public function __construct(
        public string $externalId,
        public ?string $url,
        public ?string $title,
        public ?string $text,
        public ?string $author,
        public ?Carbon $publishedAt,
        public array $topics = [],
        public string $format = 'article',
        public ?string $language = null,
        public array $metrics = [],
        public array $fieldsCollected = [],
    ) {}
}
