<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Shared\Http\Rules;

trait PasswordValidationRules
{
    /** @return list<mixed> */
    protected function passwordRules(): array
    {
        return Rules::password();
    }
}
