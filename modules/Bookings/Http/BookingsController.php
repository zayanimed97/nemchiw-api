<?php

namespace Modules\Bookings\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Actions\BookingTransitions;
use Modules\Bookings\Actions\FileReport;
use Modules\Bookings\Models\BookingReport;
use Modules\Bookings\Actions\ScanCode;
use Modules\Centres\Contracts\CentreListing;
use Modules\Parties\Contracts\PartyRoster;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\StayPresenter;

final class BookingsController
{
    public function __construct(private readonly BookingTransitions $transitions, private readonly StayPresenter $presenter) {}

    public function store(AskRequest $request, string $id): JsonResponse
    {
        $input = $request->validated();
        $partyId = isset($input['partyId']) ? strtolower($input['partyId']) : null;
        $memberIds = $partyId === null ? [] : app(PartyRoster::class)->forStay($partyId, $this->userId($request))['memberIds'];
        // A party books for everyone in it: the head count covers the leader and every member.
        if (count(array_unique([$this->userId($request), ...$memberIds])) > (int) $input['people']) {
            throw new ApiException(ApiErrorCode::GroupDoesNotFit, 'The party has more people than this booking');
        }
        $booking = $this->transitions->ask($id, $this->userId($request), $input, $partyId, $memberIds);

        return $this->answer($booking);
    }

    public function accept(AcceptRequest $request, string $id): JsonResponse
    {
        return $this->answer($this->transitions->accept(Booking::query()->findOrFail($id), $this->userId($request), $request->validated()));
    }

    public function transition(Request $request, string $id, string $action): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);

        return $this->answer($this->transitions->{$action}($booking, $this->userId($request)));
    }

    public function scan(Request $request, string $id, ScanCode $scan, CentreListing $listing): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $booking = $scan($id, $this->userId($request), (string) $request->input('code'));
        $centre = $listing->listing($booking->centre_id);

        return new JsonResponse([
            'booking' => $this->presenter->booking($booking->fresh()),
            'safety' => [
                'centreName' => $centre['name'] ?? null, 'phone' => $centre['phone'] ?? null,
                'latitude' => $centre['latitude'] ?? null, 'longitude' => $centre['longitude'] ?? null,
                'checkIn' => $booking->check_in->format('Y-m-d'), 'nights' => $booking->nights,
                'checkinFrom' => $centre['checkinFrom'] ?? null, 'checkoutBy' => $centre['checkoutBy'] ?? null,
            ],
        ]);
    }

    public function report(Request $request, string $id, FileReport $file): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'in:'.implode(',', BookingReport::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $file(Booking::query()->findOrFail($id), $this->userId($request), $data['reason'], $data['note'] ?? null);

        return new JsonResponse(['status' => 'open']);
    }

    private function answer(Booking $booking): JsonResponse
    {
        return new JsonResponse(['booking' => $this->presenter->booking($booking->fresh())]);
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()->getAuthIdentifier();
    }
}
