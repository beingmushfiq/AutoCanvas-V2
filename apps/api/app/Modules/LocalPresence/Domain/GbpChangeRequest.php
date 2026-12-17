<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $location_id
 * @property array<string, string> $changes
 * @property string|null $note
 * @property string $status
 * @property string|null $error
 * @property string|null $created_by
 * @property string|null $consent_by
 * @property Carbon|null $consent_at
 * @property Carbon|null $applied_at
 * @property Carbon $created_at
 */
final class GbpChangeRequest extends Model
{
    use HasUuids;

    protected $table = 'business_profile_change_requests';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'consent_at' => 'datetime', 'applied_at' => 'datetime'];
    }
}
