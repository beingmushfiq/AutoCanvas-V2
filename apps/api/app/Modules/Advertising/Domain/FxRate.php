<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Explicit FX conversion rates with provenance and timestamp.
 * Never guess or silently hardcode exchange rates.
 *
 * @property string $id
 * @property string $base_currency
 * @property string $quote_currency
 * @property string $rate_decimal
 * @property string $source
 * @property Carbon $as_of_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class FxRate extends Model
{
    use HasUuids;

    protected $table = 'fx_rates';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rate_decimal' => 'string',
            'as_of_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'base_currency' => $this->base_currency,
            'quote_currency' => $this->quote_currency,
            'rate_decimal' => $this->rate_decimal,
            'source' => $this->source,
            'as_of_at' => $this->as_of_at->toIso8601String(),
        ];
    }
}
