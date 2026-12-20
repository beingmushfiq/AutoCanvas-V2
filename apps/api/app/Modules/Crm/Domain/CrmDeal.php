<?php

declare(strict_types=1);

namespace App\Modules\Crm\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $pipeline_id
 * @property string|null $contact_id
 * @property string|null $company_id
 * @property string|null $owner_id
 * @property string $title
 * @property string $stage_key
 * @property int $amount_minor
 * @property string $currency
 * @property string $status
 * @property Carbon|null $expected_close_on
 * @property array<string, mixed>|null $attribution
 * @property Carbon $created_at
 */
final class CrmDeal extends Model
{
    use HasUuids;

    protected $table = 'crm_deals';

    protected $guarded = [];

    protected $attributes = ['amount_minor' => 0, 'currency' => 'USD', 'status' => 'open'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'expected_close_on' => 'date', 'attribution' => 'array'];
    }
}
