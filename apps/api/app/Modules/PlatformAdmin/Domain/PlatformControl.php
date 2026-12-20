<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Runtime-mutable platform kill switch or feature flag override.
 *
 * @property string $key
 * @property string $category
 * @property bool $value
 * @property string $description
 * @property string|null $reason
 * @property string|null $updated_by
 * @property Carbon|null $updated_at
 */
final class PlatformControl extends Model
{
    protected $table = 'platform_controls';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'boolean'];
    }
}
