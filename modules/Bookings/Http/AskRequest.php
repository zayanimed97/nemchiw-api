<?php

namespace Modules\Bookings\Http;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class AskRequest extends FormRequest
{
    public function rules(): array
    {
        $today = CarbonImmutable::now('Africa/Tunis')->format('Y-m-d');

        return [
            'checkIn' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}", 'before:'.CarbonImmutable::now()->addYear()->format('Y-m-d')],
            'nights' => ['required', 'integer', 'between:1,'.config('bookings.max_nights')],
            'people' => ['required', 'integer', 'between:1,'.config('bookings.max_people')],
            'note' => ['nullable', 'string', 'max:500'],
            'partyId' => ['nullable', 'string', 'size:26'],
            'lines' => ['required', 'array', 'min:1', 'max:10'],
            'lines.*.optionId' => ['required', 'string', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'between:0,100'],
            'extras' => ['present', 'array', 'max:30'],
            'extras.*.extraId' => ['required', 'string', 'distinct'],
            'extras.*.quantity' => ['required', 'integer', 'between:1,100'],
        ];
    }
}
