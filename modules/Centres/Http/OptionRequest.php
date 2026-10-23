<?php

namespace Modules\Centres\Http;

use Illuminate\Foundation\Http\FormRequest;

final class OptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...Localized::rules('name', 60, true),
            ...Localized::rules('included', 200, false),
            'unit' => ['required', 'in:person,unit'],
            'capacity' => ['nullable', 'required_if:unit,unit', 'integer', 'between:1,20'],
            'priceTnd' => ['required', 'integer', 'between:1,100000'],
            'defaultAllocation' => ['required', 'integer', 'between:0,1000'],
            'breakfastIncluded' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'between:0,100'],
        ];
    }
}
