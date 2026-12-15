<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $flow_id
 * @property int $version
 * @property list<string> $keywords
 * @property list<array{type: string, text: string, field?: string|null}> $steps
 * @property Carbon $created_at
 */
final class WaFlowVersion extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'whatsapp_flow_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'steps' => 'array', 'created_at' => 'datetime'];
    }
}
