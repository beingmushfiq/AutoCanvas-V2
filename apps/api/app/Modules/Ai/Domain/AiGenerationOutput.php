<?php

declare(strict_types=1);

namespace App\Modules\Ai\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One generated variant. Plain text; issues are checks against brand rules and destinations.
 *
 * @property string $id
 * @property string $ai_generation_job_id
 * @property int $position
 * @property string $text
 * @property list<array{code: string, message: string, severity?: string, category?: string}> $issues
 */
final class AiGenerationOutput extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issues' => 'array'];
    }
}
