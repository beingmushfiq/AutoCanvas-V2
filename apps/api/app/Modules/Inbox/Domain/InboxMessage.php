<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Inbound text is untrusted data from the network: shown as plain text, never treated as instructions.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $inbox_conversation_id
 * @property string $direction in|out
 * @property string|null $external_id
 * @property string $author_name
 * @property string $body
 * @property string $status received|draft|sending|sent|failed|unknown
 * @property string|null $idempotency_key
 * @property string|null $created_by
 * @property string|null $sent_by
 * @property string|null $error
 * @property Carbon $occurred_at
 * @property-read InboxConversation $conversation
 */
final class InboxMessage extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<InboxConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(InboxConversation::class, 'inbox_conversation_id');
    }
}
