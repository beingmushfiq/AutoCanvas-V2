<?php

declare(strict_types=1);

namespace App\Modules\Feed\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A normalized item collected from a source. Its text is untrusted data: plain text only, never HTML.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $feed_source_id
 * @property string $dedupe_key
 * @property string $external_id
 * @property string|null $canonical_url
 * @property string|null $author_name
 * @property string|null $title
 * @property string|null $text_excerpt
 * @property string $content_format
 * @property string|null $language
 * @property list<string> $topics
 * @property list<array{key: string, value: int|float, captured_at: string, definition: string}> $metrics
 * @property list<string> $fields_collected
 * @property Carbon|null $published_at
 * @property Carbon $collected_at
 * @property Carbon $sort_at
 * @property-read FeedSource $source
 */
final class FeedItem extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'topics' => 'array', 'metrics' => 'array', 'fields_collected' => 'array',
            'published_at' => 'datetime', 'collected_at' => 'datetime', 'sort_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FeedSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(FeedSource::class, 'feed_source_id');
    }

    /** Text used for matching brand terms and topics. */
    public function searchableText(): string
    {
        return mb_strtolower(trim(($this->title ?? '').' '.($this->text_excerpt ?? '').' '.implode(' ', $this->topics)));
    }
}
