<?php

declare(strict_types=1);

namespace App\Modules\Brands\Http\Requests;

use App\Shared\Http\Rules;
use Illuminate\Foundation\Http\FormRequest;

final class BrandRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $sometimes = $creating ? [] : ['sometimes'];

        return [
            'name' => [...$sometimes, 'required', 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'website_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https,http'],
            'category' => ['sometimes', 'nullable', 'string', 'max:120'],
            'primary_locale' => ['sometimes', ...Rules::locale()],
            'timezone' => ['sometimes', ...Rules::timezone()],
            ...($creating ? [] : [
                'status' => ['sometimes', 'string', 'in:active,archived'],
                'logo_asset_id' => ['sometimes', 'nullable', 'uuid'],
            ]),
        ];
    }
}
