<?php

declare(strict_types=1);

namespace App\Modules\Feed\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property string $name
 * @property array<string, string> $filters
 * @property Carbon $created_at
 */
final class FeedSavedView extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
