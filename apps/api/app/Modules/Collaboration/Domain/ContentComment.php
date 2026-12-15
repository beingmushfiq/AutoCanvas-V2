<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $content_item_id
 * @property int $version_number
 * @property string|null $author_id
 * @property string $body
 * @property list<string> $mentions
 * @property Carbon|null $resolved_at
 * @property string|null $resolved_by
 * @property Carbon $created_at
 * @property-read User|null $author
 */
final class ContentComment extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['mentions' => 'array', 'resolved_at' => 'datetime', 'version_number' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
