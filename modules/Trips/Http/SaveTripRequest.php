<?php

namespace Modules\Trips\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Support\TunisianPhone;
use Modules\Trips\Support\Transport;
use Modules\Trips\Support\TripKind;

/** POST /trips (every field) and POST or PATCH /trips/{id} (any subset). Cross-field rules run in SaveTrip. */
final class SaveTripRequest extends FormRequest
{
    public function rules(): array
    {
        $create = $this->route('id') === null; // edits arrive as POST too (host firewall)
        $req = $create ? 'required' : 'sometimes';

        return [
            'kind' => [$req, Rule::in(TripKind::ALL)],
            'title' => [$req, 'string', 'max:80'],
            'description' => [$req, 'string', 'max:2000'],
            'destination' => [$req, 'array:kind,id'],
            'destination.kind' => ['required_with:destination', Rule::in(PlaceKind::ALL)],
            'destination.id' => ['required_with:destination', 'string', 'max:64'],
            'meetupUrl' => [$req, 'string', 'max:500', 'url:https'],
            'meetupAt' => [$req, 'date'],
            'startsAt' => [$req, 'date'],
            'endsAt' => [$req, 'date'],
            'seats' => [$req, 'integer', 'between:1,20'],
            'priceTnd' => [$create ? 'present' : 'sometimes', 'nullable', 'integer', 'between:1,5000'],
            'womenOnly' => [$create ? 'required' : 'sometimes', 'boolean'],
            'verifiedOnly' => ['sometimes', 'boolean'],
            'transport' => ['sometimes', Rule::in(Transport::ALL)],
            'vehicles' => ['sometimes', 'array', 'max:1'],
            'vehicles.*' => ['array:type,seats'],
            'vehicles.*.type' => ['required', Rule::in(Transport::VEHICLE_TYPES)],
            'vehicles.*.seats' => ['required', 'integer', 'between:1,'.Transport::MAX_SEATS],
            'driversMeetupUrl' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https'],
            'driversMeetupAt' => ['sometimes', 'nullable', 'date'],
            'seriesId' => [$create ? 'sometimes' : 'prohibited', 'string', 'size:26'],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
            'tripContact' => ['sometimes', 'nullable', 'array:name,phone,locale'],
            'tripContact.name' => ['required_with:tripContact', 'string', 'max:60'],
            'tripContact.phone' => ['required_with:tripContact', 'string', 'regex:'.TunisianPhone::PATTERN],
            'tripContact.locale' => ['required_with:tripContact', Rule::in(['ar', 'fr', 'en'])],
        ];
    }
}
