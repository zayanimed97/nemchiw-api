<?php

namespace Modules\Reviews\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\Stays;
use Modules\Shared\Events\ReviewInviteDue;
use Modules\Shared\Events\StayReviewInviteDue;
use Modules\Trips\Contracts\TripRequests;

/**
 * From 09:00 Tunis, invites every scanned camper of the trips that ended yesterday (Tunis
 * calendar day) to review them. Once per person per trip, however often or late it runs.
 */
final class SendInvites
{
    private const TZ = 'Africa/Tunis';

    public function __construct(private readonly TripRequests $trips, private readonly Stays $stays) {}

    /** @return int invites sent */
    public function __invoke(): int
    {
        $now = CarbonImmutable::now(self::TZ);
        if ($now->hour < 9) {
            return 0;
        }
        $today = $now->startOfDay();
        $sent = 0;
        foreach ($this->trips->finishedEndingBetween($today->subDay(), $today) as $trip) {
            foreach ($trip['memberIds'] as $userId) {
                $inserted = DB::table('review_invites')->insertOrIgnore(['trip_id' => $trip['tripId'], 'user_id' => $userId, 'sent_at' => now()]);
                if ($inserted === 1) {
                    event(new ReviewInviteDue($userId, $trip['tripId'], $trip['placeName']));
                    $sent++;
                }
            }
        }

        foreach ($this->stays->finishedCheckingOutBetween($today->subDay(), $today) as $stay) {
            foreach ($stay['memberIds'] as $userId) {
                $inserted = DB::table('stay_review_invites')->insertOrIgnore(['booking_id' => $stay['bookingId'], 'user_id' => $userId, 'sent_at' => now()]);
                if ($inserted === 1) {
                    event(new StayReviewInviteDue($userId, $stay['bookingId'], $stay['placeName']));
                    $sent++;
                }
            }
        }

        return $sent;
    }
}
