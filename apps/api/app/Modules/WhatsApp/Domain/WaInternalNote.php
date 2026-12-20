<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Team-only internal note on a WhatsApp conversation; never sent to customers.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $conversation_id
 * @property string|null $author_id
 * @property string $body
 * @property Carbon $created_at
 * @property-read User|null $author
 */
final class WaInternalNote extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_internal_notes';

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
