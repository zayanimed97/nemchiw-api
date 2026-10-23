<?php

namespace Modules\Centres\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ExtraRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...Localized::rules('name', 60, true),
            'priceTnd' => ['present', 'nullable', 'integer', 'between:0,100000'],
            'per' => ['required', 'in:stay,night'],
            'stock' => ['present', 'nullable', 'integer', 'between:0,1000'],
            'position' => ['sometimes', 'integer', 'between:0,100'],
        ];
    }
}
