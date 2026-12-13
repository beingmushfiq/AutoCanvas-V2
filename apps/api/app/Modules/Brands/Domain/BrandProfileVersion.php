<?php

declare(strict_types=1);

namespace App\Modules\Brands\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One version of a brand profile. Drafts are editable; approved and superseded versions are
 * immutable so content generated from them stays traceable (docs/DATA_MODEL.md §3).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $brand_id
 * @property int $version
 * @property string $status
 * @property int $revision
 * @property array<string, mixed> $profile
 * @property string $checksum
 * @property string|null $change_summary
 * @property string|null $created_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon $created_at
 * @property-read User|null $creator
 * @property-read User|null $approver
 */
class BrandProfileVersion extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const SUPERSEDED = 'superseded';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['profile' => 'array', 'version' => 'integer', 'revision' => 'integer', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            // Approved content is frozen; only the status may move on (approved -> superseded).
            $original = $version->getOriginal('status');
            if ($original !== self::DRAFT && array_keys($version->getDirty()) !== ['status']) {
                throw new LogicException('Approved brand profile versions are immutable.');
            }
        });
        static::deleting(function (self $version): void {
            if ($version->status !== self::DRAFT) {
                throw new LogicException('Only draft brand profile versions can be deleted.');
            }
        });
    }

    public function unconfirmedFactCount(): int
    {
        return BrandProfile::unconfirmedFacts($this->profile);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
