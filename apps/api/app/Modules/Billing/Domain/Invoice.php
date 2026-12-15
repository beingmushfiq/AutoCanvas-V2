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
 * @property string $gateway_invoice_id
 * @property string|null $number
 * @property string $status
 * @property int $amount_due
 * @property int $amount_paid
 * @property string $currency
 * @property string|null $description
 * @property string|null $hosted_url
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property Carbon $issued_at
 * @property Carbon|null $paid_at
 */
final class Invoice extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_due' => 'integer', 'amount_paid' => 'integer', 'period_start' => 'datetime', 'period_end' => 'datetime', 'issued_at' => 'datetime', 'paid_at' => 'datetime'];
    }
}
