<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Shared\Http\Rules;
use Illuminate\Foundation\Http\FormRequest;

final class ProfileUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1', 'max:100'],
            'locale' => ['sometimes', ...Rules::locale()],
            'timezone' => ['sometimes', ...Rules::timezone()],
            'theme_mode' => ['sometimes', 'string', 'in:system,light,dark'],
        ];
    }
}
