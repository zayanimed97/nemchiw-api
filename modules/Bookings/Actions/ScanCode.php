<?php

namespace Modules\Bookings\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingMember;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\JoinCode;

/**
 * The camper scans the centre's code when they pay: at the gate, or earlier when the centre
 * takes payment in advance. Works from accept until the end of the check-in day (Tunis).
 */
final class ScanCode
{
    public function __construct(private readonly BookingTransitions $transitions, private readonly CentreManagers $managers) {}

    public function __invoke(string $bookingId, string $userId, string $code): Booking
    {
        $key = "stay-scan:{$bookingId}";
        $max = (int) config('trips.code_max_attempts');
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ApiException(ApiErrorCode::RateLimited, 'Too many wrong codes. Try again in a few minutes', RateLimiter::availableIn($key));
        }
        $booking = Booking::query()->findOrFail($bookingId);

        $outcome = $this->transitions->locked($booking->centre_id, function () use ($bookingId, $userId, $code) {
            $booking = Booking::query()->findOrFail($bookingId);
            if (! BookingMember::query()->where('booking_id', $bookingId)->where('user_id', $userId)->exists()) {
                throw new ApiException(ApiErrorCode::Forbidden, 'This is not your booking');
            }
            if ($booking->status !== BookingStatus::ACCEPTED) {
                throw new ApiException(ApiErrorCode::NotAccepted, 'This booking is no longer open');
            }
            if ($this->managers->ownerOf($booking->centre_id) === null) {
                throw new ApiException(ApiErrorCode::NotBookable, 'This centre has no manager right now');
            }
            $today = CarbonImmutable::now('Africa/Tunis')->format('Y-m-d');
            if ($today > $booking->check_in->format('Y-m-d')) {
                throw new ApiException(ApiErrorCode::ScanWindowOver, 'The check-in day is over');
            }
            $check = JoinCode::check(base64_decode((string) $booking->code_secret, true) ?: '', $code, now()->getTimestamp());
            if ($check !== 'ok') {
                return $check; // counted outside the transaction
            }
            $booking->forceFill(['status' => BookingStatus::JOINED, 'joined_at' => now(), 'code_secret' => null])->save();
            BookingMember::query()->where('booking_id', $booking->id)->update(['scanned_at' => now()->format('Y-m-d H:i:s.v')]);
            $this->transitions->announce($booking, 'scanned', 'camper');

            return $booking;
        });

        if (is_string($outcome)) {
            RateLimiter::hit($key, (int) config('trips.code_lock_seconds'));
            throw $outcome === 'expired'
                ? new ApiException(ApiErrorCode::CodeExpired, 'That code has expired')
                : new ApiException(ApiErrorCode::InvalidCode, 'That code is not right');
        }

        return $outcome;
    }
}
