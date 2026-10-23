<?php

namespace Modules\Bookings\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\StayPresenter;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Contracts\CentreListing;
use Modules\Shared\Support\Iso;

/** The stays I'm on (as the booker or a party member): open ones and those ended in the last 14 days. */
final class MyStaysController
{
    public function __invoke(Request $request, StayPresenter $presenter, CentreListing $listing): JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        $since = now()->subDays((int) config('bookings.details_days'));
        $bookings = Booking::query()->whereHas('members', fn ($q) => $q->where('user_id', $userId))
            ->where(fn ($q) => $q->whereIn('status', BookingStatus::OPEN)->orWhere('ended_at', '>=', $since))
            ->with(['lines', 'extras', 'members'])->orderBy('check_in')->get();
        $centres = [];
        $stays = $bookings->map(function (Booking $b) use ($presenter, $listing, &$centres) {
            $centre = $centres[$b->centre_id] ??= $listing->listing($b->centre_id);

            return [
                ...$presenter->booking($b),
                'centre' => $centre === null ? null : [
                    'id' => $centre['centreId'], 'name' => $centre['name'], 'phone' => $centre['phone'],
                    'latitude' => $centre['latitude'], 'longitude' => $centre['longitude'],
                    'checkinFrom' => $centre['checkinFrom'], 'checkoutBy' => $centre['checkoutBy'],
                ],
            ];
        })->values()->all();

        return new JsonResponse(['stays' => $stays, 'serverTime' => Iso::format(now())]);
    }
}
