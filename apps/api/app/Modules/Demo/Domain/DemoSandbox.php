<?php

declare(strict_types=1);

namespace App\Modules\Demo\Domain;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visitor's live demo (D-235): a fictional workspace and its throwaway user, deleted at expiry.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property string $ip_hash
 * @property string $locale
 * @property Carbon $expires_at
 * @property Carbon|null $ready_at
 * @property Carbon $created_at
 * @property-read Workspace $workspace
 * @property-read User $user
 */
final class DemoSandbox extends Model
{
    use HasUuids;

    protected $table = 'demo_sandboxes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'ready_at' => 'datetime'];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
