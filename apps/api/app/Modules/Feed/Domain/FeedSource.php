<?php

declare(strict_types=1);

namespace App\Modules\Feed\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $kind
 * @property string|null $social_account_id
 * @property string|null $url
 * @property string|null $url_hash
 * @property string $title
 * @property string|null $site_url
 * @property string $status
 * @property Carbon|null $last_fetched_at
 * @property Carbon|null $last_success_at
 * @property Carbon|null $next_fetch_at
 * @property int $consecutive_failures
 * @property string|null $last_error
 * @property array<string, mixed>|null $checkpoint
 * @property int $items_collected
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read SocialAccount|null $account
 * @property-read Brand|null $brand
 */
final class FeedSource extends Model
{
    use HasUuids;

    public const CONNECTED = 'connected_account';

    public const RSS = 'rss';

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const FAILING = 'failing';

    protected $guarded = [];

    protected $attributes = ['status' => self::ACTIVE, 'consecutive_failures' => 0, 'items_collected' => 0];

    protected function casts(): array
    {
        return [
            'last_fetched_at' => 'datetime', 'last_success_at' => 'datetime', 'next_fetch_at' => 'datetime',
            'checkpoint' => 'array', 'consecutive_failures' => 'integer', 'items_collected' => 'integer',
        ];
    }

    /** @return BelongsTo<SocialAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<FeedItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FeedItem::class);
    }

    /** fresh: fetched within 2 hours; stale: no success for a day; failing: repeated errors. */
    public function freshness(): string
    {
        return match (true) {
            $this->status === self::PAUSED => 'paused',
            $this->status === self::FAILING => 'failing',
            // Never worked yet: "checking" until the first attempt, then say it isn't updating.
            $this->last_success_at === null => $this->consecutive_failures > 0 ? 'failing' : 'pending',
            $this->last_success_at->gt(now()->subHours(2)) => 'fresh',
            $this->last_success_at->gt(now()->subDay()) => 'recent',
            default => 'stale',
        };
    }
}
