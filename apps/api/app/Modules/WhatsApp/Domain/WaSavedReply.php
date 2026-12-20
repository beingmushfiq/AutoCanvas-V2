<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $title
 * @property string|null $shortcut
 * @property string $body
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WaSavedReply extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_saved_replies';

    protected $guarded = [];
}
