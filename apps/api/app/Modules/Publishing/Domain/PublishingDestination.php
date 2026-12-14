<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Domain;

use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $content_item_id
 * @property string $content_version_id
 * @property string $social_account_id
 * @property string $status
 * @property Carbon $scheduled_at
 * @property string $timezone
 * @property string $idempotency_key
 * @property int $attempt_count
 * @property Carbon|null $next_attempt_at
 * @property int $check_count
 * @property Carbon|null $next_check_at
 * @property Carbon|null $locked_until
 * @property string|null $provider_post_id
 * @property string|null $provider_url
 * @property Carbon|null $published_at
 * @property string|null $last_error_code
 * @property string|null $last_error
 * @property-read ContentItem $item
 * @property-read ContentVersion $version
 * @property-read SocialAccount $account
 */
class PublishingDestination extends Model
{
    use HasUuids;

    public const SCHEDULED = 'scheduled';

    public const PUBLISHING = 'publishing';

    public const PROVIDER_PROCESSING = 'provider_processing';

    public const PUBLISHED = 'published';

    public const FAILED = 'failed';

    public const UNKNOWN_OUTCOME = 'unknown_outcome';

    public const NEEDS_REAUTH = 'needs_reauthorization';

    public const CANCELLED = 'cancelled';

    /** Statuses where the outcome is still open. */
    public const IN_FLIGHT = [self::PUBLISHING, self::PROVIDER_PROCESSING, self::UNKNOWN_OUTCOME];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime', 'next_attempt_at' => 'datetime', 'next_check_at' => 'datetime',
            'locked_until' => 'datetime', 'published_at' => 'datetime', 'attempt_count' => 'integer', 'check_count' => 'integer',
        ];
    }

    /** @return BelongsTo<ContentItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'content_item_id')->withTrashed();
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'content_version_id');
    }

    /** @return BelongsTo<SocialAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /** @return HasMany<PublishingAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(PublishingAttempt::class, 'destination_id');
    }
}
