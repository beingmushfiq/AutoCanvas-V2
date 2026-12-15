<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $deliverable_id
 * @property string|null $revision_id
 * @property string|null $author_id
 * @property string $body
 * @property int|null $at_seconds
 * @property Carbon $created_at
 * @property-read User|null $author
 */
final class UgcReviewComment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'ugc_review_comments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'at_seconds' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
