<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $message_id
 * @property string $status
 * @property string|null $error
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 */
final class WaStatusEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'whatsapp_message_status_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
