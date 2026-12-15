<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $wa_id
 * @property string $reason
 * @property string|null $note
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WaSuppression extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_suppressions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [];
    }
}
