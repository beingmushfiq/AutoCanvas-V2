<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain;

use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $plan_key
 * @property string $interval
 * @property string $status
 * @property string $gateway
 * @property string $currency
 * @property string|null $gateway_customer_id
 * @property string|null $gateway_subscription_id
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $renewal_reminded_at
 * @property bool $cancel_at_period_end
 * @property bool $auto_renew
 * @property Carbon|null $ended_at
 * @property Carbon|null $last_event_at
 * @property-read Workspace $workspace
 */
final class Subscription extends Model
{
    use HasUuids;

    /** States in which the paid plan applies (a failed payment keeps it during the grace period). */
    public const LIVE = ['trialing', 'active', 'past_due', 'grace_period'];

    public const STATUSES = ['incomplete', 'trialing', 'active', 'past_due', 'grace_period', 'suspended', 'cancelled', 'expired'];

    protected $guarded = [];

    protected $attributes = ['currency' => 'USD', 'auto_renew' => true];

    protected function casts(): array
    {
        return [
            'current_period_start' => 'datetime', 'current_period_end' => 'datetime', 'trial_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime', 'renewal_reminded_at' => 'datetime', 'ended_at' => 'datetime',
            'last_event_at' => 'datetime', 'cancel_at_period_end' => 'boolean', 'auto_renew' => 'boolean',
        ];
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
