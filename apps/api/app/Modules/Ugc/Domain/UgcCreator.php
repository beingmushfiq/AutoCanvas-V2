<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $user_id
 * @property string $name
 * @property string $email
 * @property string|null $handle
 * @property string|null $country
 * @property list<string> $languages
 * @property list<string> $niches
 * @property string|null $portfolio_url
 * @property string|null $rate_note
 * @property string|null $notes
 * @property string $status
 * @property Carbon $created_at
 */
final class UgcCreator extends Model
{
    use HasUuids;

    protected $table = 'ugc_creators';

    protected $guarded = [];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['languages' => 'array', 'niches' => 'array'];
    }
}
