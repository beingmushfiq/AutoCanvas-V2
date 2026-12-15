<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $flow_id
 * @property int $flow_version
 * @property string $conversation_id
 * @property int $step
 * @property string $status
 * @property array<string, string> $answers
 * @property Carbon $created_at
 */
final class WaFlowRun extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_flow_runs';

    protected $guarded = [];

    protected $attributes = ['status' => 'running', 'step' => 0];

    protected function casts(): array
    {
        return ['answers' => 'array', 'step' => 'integer', 'flow_version' => 'integer'];
    }
}
