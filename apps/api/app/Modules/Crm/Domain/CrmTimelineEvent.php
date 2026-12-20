<?php

declare(strict_types=1);

namespace App\Modules\Crm\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $contact_id
 * @property string|null $deal_id
 * @property string $type
 * @property string $source
 * @property string $summary
 * @property array<string, mixed>|null $metadata
 * @property string|null $actor_id
 * @property Carbon $occurred_at
 * @property-read User|null $actor
 */
final class CrmTimelineEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'crm_timeline_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
