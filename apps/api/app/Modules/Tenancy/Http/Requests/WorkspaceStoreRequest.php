<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Shared\Http\Rules;
use Illuminate\Foundation\Http\FormRequest;

final class WorkspaceStoreRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'organization_name' => ['nullable', 'string', 'min:2', 'max:100'],
            'timezone' => ['nullable', ...Rules::timezone()],
            'locale' => ['nullable', ...Rules::locale()],
            'currency' => ['nullable', ...Rules::currency()],
        ];
    }
}
