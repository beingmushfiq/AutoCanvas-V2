<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Shared\Http\Rules;
use Illuminate\Foundation\Http\FormRequest;

final class WorkspaceUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:100'],
            'timezone' => ['sometimes', ...Rules::timezone()],
            'locale' => ['sometimes', ...Rules::locale()],
            'currency' => ['sometimes', ...Rules::currency()],
            'mfa_required' => ['sometimes', 'boolean'],
            'allow_self_approval' => ['sometimes', 'boolean'],
        ];
    }
}
