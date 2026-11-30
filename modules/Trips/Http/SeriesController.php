<?php

namespace Modules\Trips\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Support\TunisianPhone;
use Modules\Trips\Actions\SaveSeries;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Services\TripPresenter;
use Modules\Trips\Support\TripKind;

final class SeriesController
{
    public function __construct(private readonly TripPresenter $presenter) {}

    public function update(Request $request, string $id, SaveSeries $save): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['sometimes', Rule::in(TripKind::ALL)],
            'title' => ['sometimes', 'string', 'max:80'],
            'description' => ['sometimes', 'string', 'max:2000'],
            'destination' => ['sometimes', 'array:kind,id'],
            'destination.kind' => ['required_with:destination', Rule::in(PlaceKind::ALL)],
            'destination.id' => ['required_with:destination', 'string', 'max:64'],
            'tripContact' => ['sometimes', 'nullable', 'array:name,phone,locale'],
            'tripContact.name' => ['required_with:tripContact', 'string', 'max:60'],
            'tripContact.phone' => ['required_with:tripContact', 'string', 'regex:'.TunisianPhone::PATTERN],
            'tripContact.locale' => ['required_with:tripContact', Rule::in(['ar', 'fr', 'en'])],
            ...SaveTripRequest::hikeRules(),
        ]);
        $series = TripSeries::query()->findOrFail($id);

        return new JsonResponse($this->presenter->series($save->update($series, $request->user()->id, $data)));
    }

    public function mine(Request $request): JsonResponse
    {
        $series = TripSeries::query()->where('organiser_id', $request->user()->id)->latest()->get();

        return new JsonResponse(['data' => $series->map(fn (TripSeries $s) => $this->presenter->series($s))->values()->all()]);
    }
}
