<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only: entries are never updated or deleted; corrections are new entries.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $entry_type
 * @property int $credits
 * @property int $balance_after
 * @property string $period
 * @property string|null $ai_generation_job_id
 * @property string|null $provider_key
 * @property string|null $model
 * @property string|null $billing_route
 * @property array<string, int>|null $quantity
 * @property int|null $amount_usd_micros
 * @property string|null $price_verified_at
 * @property string $idempotency_key
 * @property string|null $actor_id
 * @property string|null $note
 * @property Carbon $created_at
 */
final class CreditLedgerEntry extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'credit_ledger';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'array', 'credits' => 'integer', 'balance_after' => 'integer', 'amount_usd_micros' => 'integer'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Ledger entries are append-only.'));
        self::deleting(fn () => throw new LogicException('Ledger entries are append-only.'));
    }
}
