<?php

namespace Modules\Trips\Http;

use Modules\Trips\Actions\ChangeTransport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Actions\CancelTrip;
use Modules\Trips\Actions\RequestTransitions;
use Modules\Trips\Actions\ScanJoinCode;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Services\CancelRefunds;
use Modules\Trips\Services\TripPresenter;

final class TripRequestsController
{
    public function __construct(private readonly RequestTransitions $transitions, private readonly TripPresenter $presenter) {}

    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'partyId' => ['nullable', 'string', 'regex:/^[0-9A-Za-z]{26}$/'], 'vehicleSeats' => ['sometimes', 'integer', 'min:0', 'max:255']]);
        $userId = $this->userId($request);
        $trip = Trip::query()->findOrFail($id);
        if (isset($data['partyId'])) {
            $this->transitions->askAsParty($trip, $userId, strtolower($data['partyId']), $data['note'] ?? null, $data['vehicleSeats'] ?? null);
        } else {
            $this->transitions->ask($trip, $userId, $data['note'] ?? null, $data['vehicleSeats'] ?? null);
        }

        return new JsonResponse($this->presenter->detail($trip->fresh(), $userId), 201);
    }

    /** POST /requests/{id}/{accept|decline|withdraw|cancel} */
    public function transition(Request $request, string $id, string $action): JsonResponse
    {
        $userId = $this->userId($request);
        $tripRequest = TripRequest::query()->findOrFail($id);
        $this->transitions->{$action}($tripRequest, $userId);

        return new JsonResponse($this->presenter->detail($tripRequest->trip()->firstOrFail(), $userId));
    }

    /** POST /requests/{id}/transport {vehicleSeats}: fewer at once, more by the organiser's yes once accepted. */
    public function changeTransport(Request $request, string $id, ChangeTransport $transport): JsonResponse
    {
        $data = $request->validate(['vehicleSeats' => ['required', 'integer', 'min:0', 'max:20']]);
        $userId = $this->userId($request);
        $tripRequest = $transport->change(TripRequest::query()->findOrFail($id), $userId, (int) $data['vehicleSeats']);

        return new JsonResponse($this->presenter->detail($tripRequest->trip()->firstOrFail(), $userId));
    }

    /** POST /requests/{id}/transport/{accept|decline|cancel}: the organiser answers, the camper takes it back. */
    public function decideTransport(Request $request, string $id, string $action, ChangeTransport $transport): JsonResponse
    {
        $userId = $this->userId($request);
        $tripRequest = $transport->{$action}(TripRequest::query()->findOrFail($id), $userId);

        return new JsonResponse($this->presenter->detail($tripRequest->trip()->firstOrFail(), $userId));
    }

    /** POST /trips/{id}/cancel {reason}: the organiser's words reach every camper. */
    public function cancelTrip(Request $request, string $id, CancelTrip $cancel): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']]);
        $userId = $this->userId($request);
        $result = $cancel(Trip::query()->findOrFail($id), $userId, 'organiser', $data['reason']);

        return new JsonResponse([
            'trip' => $this->presenter->detail($result['trip']->refresh(), $userId),
            'refunded' => $result['refunded'],
            'refundReason' => $result['refundReason'],
        ]);
    }

    /** GET /trips/{id}/cancel-preview: what cancelling now would do with the credits (nothing is written). */
    public function cancelPreview(Request $request, string $id, CancelRefunds $refunds): JsonResponse
    {
        $trip = Trip::query()->findOrFail($id);
        if ($trip->organiser_id !== $this->userId($request)) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can cancel this trip');
        }
        $decision = $refunds->decide($trip, 'organiser');

        return new JsonResponse([
            'refundable' => $decision['refundable'],
            'refundReason' => $decision['refundReason'],
            'weather' => $decision['weather'] === 'unavailable' ? 'unavailable' : 'ok',
            'then' => $decision['then'],
            'now' => $decision['now'],
        ]);
    }

    public function scan(Request $request, string $id, ScanJoinCode $scan): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $userId = $this->userId($request);
        $joined = $scan($id, $userId, $data['code']);

        return new JsonResponse($this->presenter->detail($joined->trip()->firstOrFail(), $userId));
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()->getAuthIdentifier();
    }
}
