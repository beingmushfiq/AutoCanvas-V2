<?php

declare(strict_types=1);

namespace App\Modules\Content\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable snapshot of a post: text, media and destinations. Never updated or deleted.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $content_item_id
 * @property int $version_number
 * @property array{text: string, media_asset_ids: list<string>, destinations: list<array{social_account_id: string, text_override: string|null}>} $body
 * @property string $checksum
 * @property string|null $brand_profile_version_id
 * @property string|null $change_summary
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read User|null $creator
 * @property-read Collection<int, ContentApproval> $approvals
 */
class ContentVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['body' => 'array', 'version_number' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Content versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Content versions are immutable.'));
    }

    /** @return list<string> */
    public function accountIds(): array
    {
        return array_map(fn (array $d): string => $d['social_account_id'], $this->body['destinations']);
    }

    public function textFor(string $socialAccountId): string
    {
        foreach ($this->body['destinations'] as $d) {
            if ($d['social_account_id'] === $socialAccountId && ($d['text_override'] ?? null) !== null && $d['text_override'] !== '') {
                return $d['text_override'];
            }
        }

        return $this->body['text'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ContentApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(ContentApproval::class);
    }
}
