<?php

namespace Modules\Trips\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Trips\Actions\Carpool;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Services\TripPresenter;

/** Carpools on a trip. Every answer is the trip as the viewer sees it, with its cars. */
final class CarsController
{
    public function __construct(private readonly Carpool $carpool, private readonly TripPresenter $presenter) {}

    /** POST /trips/{id}/cars {seats, leavingFrom?, leavesAt?} */
    public function store(Request $request, string $id): JsonResponse
    {
        $trip = Trip::query()->findOrFail($id);
        $this->carpool->offer($trip, $this->userId($request), $this->carInput($request, true));

        return $this->trip($request, $trip->id);
    }

    /** POST /cars/{id} */
    public function update(Request $request, string $id): JsonResponse
    {
        $car = $this->carpool->edit(TripCar::query()->findOrFail($id), $this->userId($request), $this->carInput($request, false));

        return $this->trip($request, $car->trip_id);
    }

    /** POST /cars/{id}/remove */
    public function remove(Request $request, string $id): JsonResponse
    {
        $car = $this->carpool->remove(TripCar::query()->findOrFail($id), $this->userId($request));

        return $this->trip($request, $car->trip_id);
    }

    /** POST /cars/{id}/rides {seats} */
    public function ask(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['seats' => ['required', 'integer', 'min:1', 'max:'.Carpool::MAX_SEATS]]);
        $car = TripCar::query()->findOrFail($id);
        $this->carpool->ask($car, $this->userId($request), (int) $data['seats']);

        return $this->trip($request, $car->trip_id);
    }

    /** POST /rides/{id}/{accept|decline|withdraw|leave|remove} */
    public function ride(Request $request, string $id, string $action): JsonResponse
    {
        $ride = TripRide::query()->findOrFail($id);
        $method = $action === 'remove' ? 'removeRider' : $action;
        $this->carpool->{$method}($ride, $this->userId($request));

        return $this->trip($request, $ride->car()->value('trip_id'));
    }

    /** @return array<string, mixed> */
    private function carInput(Request $request, bool $creating): array
    {
        return $request->validate([
            'seats' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1', 'max:'.Carpool::MAX_SEATS],
            'leavingFrom' => ['sometimes', 'nullable', 'string', 'max:60'],
            'leavesAt' => ['sometimes', 'nullable', 'date'],
        ]);
    }

    private function trip(Request $request, string $tripId): JsonResponse
    {
        return new JsonResponse($this->presenter->detail(Trip::query()->findOrFail($tripId), $this->userId($request)));
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()->getAuthIdentifier();
    }
}
