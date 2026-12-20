<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MemberUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_keys' => ['required', 'array', 'min:1', 'max:10'],
            'role_keys.*' => ['required', 'string', 'distinct', 'max:64'],
            'brand_ids' => ['sometimes', 'array', 'max:100'],
            'brand_ids.*' => ['uuid', 'distinct'],
        ];
    }
}
