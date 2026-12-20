<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property string $scope
 * @property string $trigger
 * @property string $action
 * @property array<string, mixed>|null $conditions
 * @property bool $dry_run
 * @property bool $enabled
 * @property bool $requires_approval
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingRule extends Model
{
    use HasUuids;

    protected $table = 'advertising_rules';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'conditions' => 'array',
            'dry_run' => 'boolean',
            'enabled' => 'boolean',
            'requires_approval' => 'boolean',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'scope' => $this->scope,
            'trigger' => $this->trigger,
            'action' => $this->action,
            'dry_run' => $this->dry_run,
            'enabled' => $this->enabled,
            'requires_approval' => $this->requires_approval,
            'conditions' => $this->conditions,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
