<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $user_id
 * @property string $theme_mode system|light|dark
 */
#[Fillable(['theme_mode', 'default_landing'])]
class UserPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = ['theme_mode' => 'system'];
}
