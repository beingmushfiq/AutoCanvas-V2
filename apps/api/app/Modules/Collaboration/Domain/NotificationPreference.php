<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property bool $in_app
 * @property bool $email
 */
final class NotificationPreference extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean'];
    }
}
