<?php

namespace Modules\Bookings\Http;

use Illuminate\Foundation\Http\FormRequest;

final class AcceptRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'lines' => ['present', 'array'],
            'lines.*.optionId' => ['required', 'string', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'between:0,100'],
            'extras' => ['present', 'array'],
            'extras.*.extraId' => ['required', 'string', 'distinct'],
            'extras.*.quantity' => ['required', 'integer', 'between:0,100'],
            'extras.*.priceTnd' => ['nullable', 'integer', 'between:0,100000'],
        ];
    }
}
