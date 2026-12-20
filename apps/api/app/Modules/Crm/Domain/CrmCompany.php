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
 * @property string $name
 * @property string|null $domain
 * @property string|null $industry
 * @property string|null $notes
 * @property Carbon $created_at
 */
final class CrmCompany extends Model
{
    use HasUuids;

    protected $table = 'crm_companies';

    protected $guarded = [];
}
