<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $conversation_id
 * @property string $direction
 * @property string $kind
 * @property string|null $body
 * @property string|null $media_url
 * @property array<string, mixed>|null $interactive
 * @property string|null $template_id
 * @property string|null $category
 * @property string $origin
 * @property string|null $campaign_id
 * @property string|null $flow_run_id
 * @property string|null $sent_by
 * @property string $status
 * @property string|null $error
 * @property string|null $provider_message_id
 * @property string|null $idempotency_key
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 * @property-read WaConversation $conversation
 */
final class WaMessage extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_messages';

    protected $guarded = [];

    protected $attributes = ['origin' => 'agent'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'interactive' => 'array'];
    }

    /** @return BelongsTo<WaConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WaConversation::class, 'conversation_id');
    }
}
