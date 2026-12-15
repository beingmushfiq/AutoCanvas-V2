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
 * @property string|null $name
 * @property list<string> $tags
 * @property string|null $language
 * @property Carbon $created_at
 */
final class WaContact extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_contacts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }
}
