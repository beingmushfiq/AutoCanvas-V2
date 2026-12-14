<?php

declare(strict_types=1);

namespace App\Modules\Feed\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property list<string> $topics
 */
final class FeedPreference extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['topics' => 'array'];
    }
}
