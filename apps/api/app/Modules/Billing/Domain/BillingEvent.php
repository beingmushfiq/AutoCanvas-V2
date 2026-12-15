<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $gateway
 * @property string $event_id
 * @property string $type
 * @property string|null $workspace_id
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 * @property string|null $outcome
 * @property string|null $error
 * @property Carbon|null $processed_at
 */
final class BillingEvent extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime', 'processed_at' => 'datetime'];
    }
}
