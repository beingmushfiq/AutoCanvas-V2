<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $account_id
 * @property string|null $brand_id
 * @property string $phone_number_id
 * @property string $display_number
 * @property string|null $verified_name
 * @property string $quality_rating
 * @property string $messaging_tier
 * @property string $status
 * @property Carbon $created_at
 * @property-read WaAccount $account
 */
final class WaNumber extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_phone_numbers';

    protected $guarded = [];

    protected $attributes = ['status' => 'active', 'quality_rating' => 'GREEN', 'messaging_tier' => 'TIER_250'];

    protected function casts(): array
    {
        return [];
    }

    /** @return BelongsTo<WaAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(WaAccount::class, 'account_id');
    }
}
