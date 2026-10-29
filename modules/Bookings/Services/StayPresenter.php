<?php

namespace Modules\Bookings\Services;

use Modules\Bookings\Models\Booking;
use Modules\Shared\Support\Iso;

/** A booking on the wire: the frozen lines and extras, never the code secret. */
final class StayPresenter
{
    public function booking(Booking $booking): array
    {
        $booking->loadMissing(['lines', 'extras', 'members']);

        return [
            'id' => $booking->id,
            'centreId' => $booking->centre_id,
            'leaderId' => $booking->leader_id,
            'partyId' => $booking->party_id,
            'checkIn' => $booking->check_in->format('Y-m-d'),
            'nights' => $booking->nights,
            'people' => $booking->people,
            'note' => $booking->note,
            'status' => $booking->status,
            'withdrawnFrom' => $booking->withdrawn_from,
            'afterChanges' => $booking->after_changes,
            'entryFeeTnd' => (int) $booking->entry_fee_tnd,
            'totalTnd' => $booking->total_tnd,
            'lines' => $booking->lines->map(fn ($l) => [
                'optionId' => $l->option_id, 'name' => $l->name, 'unit' => $l->unit, 'capacity' => $l->capacity,
                'priceTnd' => $l->price_tnd, 'quantity' => $l->quantity, 'askedQuantity' => $l->asked_quantity,
            ])->values()->all(),
            'extras' => $booking->extras->map(fn ($e) => [
                'extraId' => $e->extra_id, 'name' => $e->name, 'per' => $e->per, 'priceTnd' => $e->price_tnd,
                'quantity' => $e->quantity, 'askedQuantity' => $e->asked_quantity, 'limited' => $e->limited,
            ])->values()->all(),
            'scanned' => $booking->members->contains(fn ($m) => $m->scanned_at !== null),
            'acceptedAt' => $booking->accepted_at === null ? null : Iso::format($booking->accepted_at),
            'endedAt' => $booking->ended_at === null ? null : Iso::format($booking->ended_at),
            'endedBy' => $booking->ended_by,
            'createdAt' => Iso::format($booking->created_at),
        ];
    }
}
