<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $campaign_id
 * @property string $creator_id
 * @property string $label
 * @property int $amount
 * @property string $currency
 * @property Carbon|null $due_on
 * @property string $status
 * @property Carbon|null $paid_on
 * @property string|null $payment_reference
 * @property string|null $evidence_asset_id
 * @property string|null $recorded_by
 * @property Carbon $created_at
 */
final class UgcPaymentMilestone extends Model
{
    use HasUuids;

    protected $table = 'ugc_payment_milestones';

    protected $guarded = [];

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'due_on' => 'date', 'paid_on' => 'date'];
    }
}
