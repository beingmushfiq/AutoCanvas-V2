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
 * @property string $phone_number_id
 * @property string $contact_id
 * @property string $status
 * @property string $control
 * @property string|null $assigned_to
 * @property string|null $review_reason
 * @property Carbon|null $last_inbound_at
 * @property Carbon|null $last_message_at
 * @property int $unread
 * @property Carbon $created_at
 * @property-read WaNumber $number
 * @property-read WaContact $contact
 */
final class WaConversation extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_conversations';

    protected $guarded = [];

    protected $attributes = ['status' => 'open', 'control' => 'human', 'unread' => 0];

    protected function casts(): array
    {
        return ['last_inbound_at' => 'datetime', 'last_message_at' => 'datetime', 'unread' => 'integer'];
    }

    /** @return BelongsTo<WaNumber, $this> */
    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'phone_number_id');
    }

    /** @return BelongsTo<WaContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(WaContact::class, 'contact_id');
    }
}
