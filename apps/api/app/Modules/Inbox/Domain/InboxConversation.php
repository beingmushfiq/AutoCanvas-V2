<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Domain;

use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $social_account_id
 * @property string|null $brand_id
 * @property string $external_id
 * @property string|null $post_external_id
 * @property string|null $post_url
 * @property string|null $post_excerpt
 * @property string $author_name
 * @property string|null $author_handle
 * @property string $status
 * @property string|null $assigned_to
 * @property bool $unread
 * @property Carbon $last_message_at
 * @property Carbon $created_at
 * @property-read SocialAccount $account
 * @property-read User|null $assignee
 * @property-read Collection<int, InboxMessage> $messages
 */
final class InboxConversation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'unread' => true];

    protected function casts(): array
    {
        return ['unread' => 'boolean', 'last_message_at' => 'datetime'];
    }

    /** @return BelongsTo<SocialAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class, 'social_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<InboxMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class)->orderBy('occurred_at')->orderBy('created_at');
    }
}
