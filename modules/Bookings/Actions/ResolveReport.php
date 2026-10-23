<?php

namespace Modules\Bookings\Actions;

use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingReport;
use Modules\Bookings\Support\BookingStatus;

/**
 * The team's decision: close with no penalty, close as a centre cancellation (counts on the
 * centre's record), or dismiss. A booking already over keeps its status.
 */
final class ResolveReport
{
    public function __construct(private readonly BookingTransitions $transitions) {}

    public function __invoke(BookingReport $report, string $outcome, string $adminId): void
    {
        if ($report->status !== 'open' || ! in_array($outcome, BookingReport::OUTCOMES, true)) {
            throw new \InvalidArgumentException("Cannot resolve a {$report->status} report as {$outcome}");
        }
        $booking = Booking::query()->findOrFail($report->booking_id);
        $this->transitions->locked($booking->centre_id, function () use ($report, $outcome, $adminId) {
            $booking = Booking::query()->findOrFail($report->booking_id);
            $open = in_array($booking->status, BookingStatus::OPEN, true);
            if ($open && $outcome === 'closed_no_penalty') {
                $this->transitions->end($booking, BookingStatus::CLOSED, 'admin');
            }
            if ($open && $outcome === 'closed_centre') {
                $this->transitions->end($booking, BookingStatus::CANCELLED, 'centre');
            }
            $report->forceFill(['status' => $outcome, 'resolved_at' => now(), 'resolved_by' => $adminId])->save();
        });
    }
}
