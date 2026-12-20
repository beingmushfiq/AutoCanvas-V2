<?php

declare(strict_types=1);

namespace App\Modules\Crm\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property bool $is_default
 * @property list<array{key: string, label: string, won?: bool, lost?: bool}> $stages
 */
final class CrmPipeline extends Model
{
    use HasUuids;

    protected $table = 'crm_pipelines';

    protected $guarded = [];

    protected $attributes = ['is_default' => false];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'stages' => 'array'];
    }
}
