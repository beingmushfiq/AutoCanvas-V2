<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $phone_number_id
 * @property string $name
 * @property string $status
 * @property int $version
 * @property list<string> $keywords
 * @property list<array{type: string, text: string, field?: string|null}> $steps
 * @property array{start: string, end: string, timezone: string, days: list<int>}|null $business_hours
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WaFlow extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_flows';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['keywords' => 'array', 'steps' => 'array', 'business_hours' => 'array', 'version' => 'integer'];
    }
}
