<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $destination_id
 * @property int $attempt_number
 * @property string|null $outcome
 * @property string|null $error_code
 * @property string|null $error_summary
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class PublishingAttempt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
