<?php

namespace Modules\Bookings\Actions;

use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingMember;
use Modules\Bookings\Models\BookingReport;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

/** The camper (any member) or the centre's manager reports a booking. One open report per person. */
final class FileReport
{
    public function __construct(private readonly CentreManagers $managers) {}

    public function __invoke(Booking $booking, string $reporterId, string $reason, ?string $note): BookingReport
    {
        $isMember = BookingMember::query()->where('booking_id', $booking->id)->where('user_id', $reporterId)->exists();
        if (! $isMember && $this->managers->ownerOf($booking->centre_id) !== $reporterId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the centre or the camper can report this');
        }
        if (BookingReport::query()->where('booking_id', $booking->id)->where('reporter_id', $reporterId)->where('status', 'open')->exists()) {
            throw new ApiException(ApiErrorCode::AlreadyRequested, 'You already reported this. We are looking at it');
        }

        return BookingReport::query()->create([
            'booking_id' => $booking->id, 'reporter_id' => $reporterId, 'reason' => $reason, 'note' => $note, 'status' => 'open',
        ]);
    }
}
