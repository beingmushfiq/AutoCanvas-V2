<?php

declare(strict_types=1);

namespace App\Modules\Content\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $content_version_id
 * @property string $status pending|approved|changes_requested|invalidated
 * @property string|null $requested_by
 * @property string|null $reviewer_id
 * @property string|null $comment
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read ContentVersion $version
 * @property-read User|null $requester
 * @property-read User|null $reviewer
 * @property-read User|null $assignee
 * @property string|null $assigned_to
 */
class ContentApproval extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'content_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
