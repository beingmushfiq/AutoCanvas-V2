<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $provider
 * @property string $event_key
 * @property string $kind
 * @property string|null $workspace_id
 * @property string|null $outcome
 * @property Carbon $received_at
 */
final class WaWebhookEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'whatsapp_webhook_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }
}
