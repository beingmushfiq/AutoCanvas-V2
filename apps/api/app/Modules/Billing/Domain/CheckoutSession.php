<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $gateway
 * @property string|null $gateway_session_id
 * @property string|null $gateway_reference
 * @property string $kind subscription|credits|renewal
 * @property string|null $plan_key
 * @property string|null $interval
 * @property string|null $pack_key
 * @property string $currency
 * @property int|null $amount
 * @property string $status
 * @property string|null $url
 * @property string|null $created_by
 * @property Carbon|null $expires_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 */
final class CheckoutSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['currency' => 'USD'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'expires_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
