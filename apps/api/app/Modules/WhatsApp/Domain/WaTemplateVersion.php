<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $template_id
 * @property int $version
 * @property string $category
 * @property string $body
 * @property string $status
 * @property string|null $rejection_reason
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WaTemplateVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'whatsapp_template_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'version' => 'integer'];
    }
}
