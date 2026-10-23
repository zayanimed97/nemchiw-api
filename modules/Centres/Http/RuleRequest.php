<?php

namespace Modules\Centres\Http;

use Illuminate\Foundation\Http\FormRequest;

final class RuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'startsOn' => ['required', 'date_format:Y-m-d'],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn', 'before:'.now()->addYears(2)->format('Y-m-d')],
            'weekdays' => ['present', 'nullable', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'optionIds' => ['present', 'nullable', 'array', 'min:1'],
            'optionIds.*' => ['string', 'size:26'],
            'places' => ['required', 'integer', 'between:0,1000'],
            'note' => ['nullable', 'string', 'max:120'],
        ];
    }
}
