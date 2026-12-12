<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Shared\Http\Rules;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // No "unique" rule: that would reveal whether the address is registered.
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => Rules::password(),
            'locale' => ['nullable', ...Rules::locale()],
            'timezone' => ['nullable', ...Rules::timezone()],
        ];
    }
}
