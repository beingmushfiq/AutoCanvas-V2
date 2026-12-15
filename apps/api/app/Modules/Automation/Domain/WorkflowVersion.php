<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable: a change is a new version.
 *
 * @property string $id
 * @property string $workflow_id
 * @property int $version
 * @property array{trigger: array{type: string, config: array<string, mixed>}, conditions: list<array{type: string, config: array<string, mixed>}>, actions: list<array{type: string, config: array<string, mixed>}>, guardrails: array<string, mixed>, scope: array{account_ids: list<string>}, autopilot_allowlist: list<string>} $definition
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WorkflowVersion extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['definition' => 'array', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Workflow versions are immutable.'));
    }
}
