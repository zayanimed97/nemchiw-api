<?php

namespace Modules\Centres\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Centres\Models\Centre;

final class ListingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...Localized::rules('description', 2000, false),
            ...Localized::rules('houseRules', 1000, false),
            'checkinFrom' => ['sometimes', 'nullable', 'date_format:H:i'],
            'entryFeeTnd' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'checkoutBy' => ['sometimes', 'nullable', 'date_format:H:i'],
            'amenities' => ['sometimes', 'array'],
            'amenities.*' => ['string', Rule::in(Centre::AMENITIES)],
            'activities' => ['sometimes', 'array'],
            'activities.*' => ['string', Rule::in(Centre::ACTIVITIES)],
            'ownActivities' => ['sometimes', 'array', 'max:3'],
            'ownActivities.*' => ['string', 'max:30'],
            'photos' => ['sometimes', 'array'],
            'photos.*' => ['string', 'size:32'],
        ];
    }
}
