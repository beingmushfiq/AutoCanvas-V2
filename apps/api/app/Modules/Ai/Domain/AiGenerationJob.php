<?php

declare(strict_types=1);

namespace App\Modules\Ai\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $brand_id
 * @property string|null $brand_profile_version_id
 * @property string|null $user_id
 * @property string $task_type
 * @property string $provider_key
 * @property string $model
 * @property string $billing_route
 * @property string $prompt_template
 * @property array<string, mixed> $input
 * @property string $status
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $reserved_credits
 * @property int $charged_credits
 * @property array<string, mixed>|null $usage
 * @property string $idempotency_key
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property-read Brand $brand
 * @property-read User|null $user
 * @property-read Collection<int, AiGenerationOutput> $outputs
 */
final class AiGenerationJob extends Model
{
    use HasUuids;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $attributes = ['status' => self::QUEUED, 'reserved_credits' => 0, 'charged_credits' => 0];

    protected function casts(): array
    {
        return [
            'input' => 'array', 'usage' => 'array', 'reserved_credits' => 'integer', 'charged_credits' => 'integer',
            'started_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AiGenerationOutput, $this> */
    public function outputs(): HasMany
    {
        return $this->hasMany(AiGenerationOutput::class)->orderBy('position');
    }
}
