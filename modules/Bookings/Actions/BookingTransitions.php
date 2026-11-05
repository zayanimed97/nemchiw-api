<?php

namespace Modules\Bookings\Actions;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\Stays;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingMember;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Identity\Contracts\People;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\BookingChanged;

/**
 * Every change to a booking, each under a lock on the centre's row so two accepts can't take
 * the same last cabin. Pending requests hold nothing; accepted and joined ones hold their lines
 * and limited extras on every night they cover.
 */
final class BookingTransitions
{
    private const TZ = 'Africa/Tunis';

    public function __construct(
        private readonly CentreListing $listing,
        private readonly CentreManagers $managers,
        private readonly People $people,
    ) {}

    /**
     * @param  array{checkIn: string, nights: int, people: int, note?: ?string, lines: list<array{optionId: string, quantity: int}>, extras: list<array{extraId: string, quantity: int}>}  $input
     */
    public function ask(string $centreId, string $userId, array $input, ?string $partyId = null, array $memberIds = []): Booking
    {
        return $this->locked($centreId, function () use ($centreId, $userId, $input, $partyId, $memberIds) {
            if (! $this->listing->bookable($centreId)) {
                throw new ApiException(ApiErrorCode::NotBookable, 'This centre is not taking requests in the app');
            }
            if (! $this->people->tripReadiness($userId)['ready']) {
                throw new ApiException(ApiErrorCode::NotTripReady, 'Finish your trip-ready profile first');
            }
            $now = CarbonImmutable::now(self::TZ);
            if ($input['checkIn'] === $now->format('Y-m-d') && $now->hour >= (int) config('bookings.today_closes_hour')) {
                throw new ApiException(ApiErrorCode::TooLateForToday, 'Tonight closed to requests at 13:00');
            }
            if ($partyId !== null && app(Stays::class)->partyBusy($partyId)) {
                throw new ApiException(ApiErrorCode::PartyBusy, 'The party already has a centre booking open');
            }
            if ($this->overlapping($centreId, [$userId, ...$memberIds], $input['checkIn'], $input['nights'])) {
                throw new ApiException(ApiErrorCode::AlreadyBooked, 'You already asked this centre for these nights');
            }
            $listing = $this->listing->listing($centreId);
            $this->assertOpen($listing['openMonths'], $input['checkIn'], $input['nights']);
            $lines = $this->lines($listing, $input['lines']);
            $extras = $this->extras($listing, $input['extras']);
            $this->assertFits($input['people'], $lines);
            $this->assertNoSpare($input['people'], $lines);
            $this->assertRoom($centreId, $input['checkIn'], $input['nights'], $lines, $extras);

            $booking = Booking::query()->create([
                'centre_id' => $centreId, 'leader_id' => $userId, 'party_id' => $partyId, 'check_in' => $input['checkIn'],
                'nights' => $input['nights'], 'people' => $input['people'], 'note' => $input['note'] ?? null,
                'entry_fee_tnd' => $listing['entryFeeTnd'] ?? 0, 'status' => BookingStatus::PENDING,
            ]);
            foreach ($lines as $line) {
                $booking->lines()->create($line + ['asked_quantity' => $line['quantity']]);
            }
            foreach ($extras as $extra) {
                $booking->extras()->create($extra + ['asked_quantity' => $extra['quantity']]);
            }
            foreach (array_unique([$userId, ...$memberIds]) as $memberId) {
                BookingMember::query()->create(['booking_id' => $booking->id, 'user_id' => $memberId]);
            }
            $this->announce($booking, 'asked', 'camper', $input['note'] ?? null);

            return $booking;
        });
    }

    /**
     * The centre accepts, adjusting quantities within what's left and pricing "to order" extras.
     *
     * @param  array{lines: list<array{optionId: string, quantity: int}>, extras: list<array{extraId: string, quantity: int, priceTnd?: ?int}>}  $input
     */
    public function accept(Booking $booking, string $actorId, array $input): Booking
    {
        // A danger alarm during the stay reaches the manager's own emergency contact.
        if (($this->people->participantDetails($actorId)['emergencyContact'] ?? null) === null) {
            throw new ApiException(ApiErrorCode::ManagerContactMissing, 'Add your emergency contact before accepting bookings');
        }

        return $this->onBooking($booking, $actorId, 'centre', [BookingStatus::PENDING], function (Booking $booking) use ($input) {
            $booking->load(['lines', 'extras']);
            $changed = false;
            $lineInput = collect($input['lines'])->keyBy('optionId');
            foreach ($booking->lines as $line) {
                $quantity = (int) ($lineInput[$line->option_id]['quantity'] ?? $line->quantity);
                $changed = $changed || $quantity !== $line->asked_quantity;
                $line->quantity = $quantity;
            }
            $extraInput = collect($input['extras'])->keyBy('extraId');
            foreach ($booking->extras as $extra) {
                $given = $extraInput[$extra->extra_id] ?? null;
                $quantity = min($extra->asked_quantity, (int) ($given['quantity'] ?? $extra->quantity));
                if ($extra->price_tnd === null && isset($given['priceTnd'])) {
                    $extra->price_tnd = (int) $given['priceTnd'];
                    $changed = true;
                }
                $changed = $changed || $quantity !== $extra->asked_quantity;
                $extra->quantity = $quantity;
            }
            $lines = $booking->lines->filter(fn ($l) => $l->quantity > 0)->map(fn ($l) => ['option_id' => $l->option_id, 'unit' => $l->unit, 'capacity' => $l->capacity, 'quantity' => $l->quantity])->values()->all();
            $extras = $booking->extras->filter(fn ($e) => $e->quantity > 0 && $e->limited)->map(fn ($e) => ['extra_id' => $e->extra_id, 'limited' => true, 'quantity' => $e->quantity])->values()->all();
            $this->assertFits($booking->people, $lines);
            $this->assertRoom($booking->centre_id, $booking->check_in->format('Y-m-d'), $booking->nights, $lines, $extras);

            $booking->lines->each->save();
            $booking->extras->each->save();
            $booking->forceFill([
                'status' => BookingStatus::ACCEPTED, 'accepted_at' => now(), 'after_changes' => $changed,
                'total_tnd' => self::total($booking), 'code_secret' => base64_encode(random_bytes(32)),
            ])->save();
            $this->announce($booking, 'accepted', 'centre', $changed ? 'changes' : null);
        });
    }

    public function decline(Booking $booking, string $actorId): Booking
    {
        return $this->onBooking($booking, $actorId, 'centre', [BookingStatus::PENDING], fn (Booking $b) => $this->end($b, BookingStatus::DECLINED, 'centre'));
    }

    public function withdraw(Booking $booking, string $actorId): Booking
    {
        return $this->onBooking($booking, $actorId, 'camper', BookingStatus::OPEN, function (Booking $booking) {
            $this->assertNotOver($booking);
            $booking->withdrawn_from = $booking->status;
            $this->end($booking, BookingStatus::WITHDRAWN, 'camper');
        });
    }

    public function cancel(Booking $booking, string $actorId): Booking
    {
        return $this->onBooking($booking, $actorId, 'centre', BookingStatus::HOLDING, function (Booking $b) {
            $this->assertNotOver($b);
            $this->end($b, BookingStatus::CANCELLED, 'centre');
        });
    }

    /** The team took the centre off bookings: pending requests are declined, with no record for anyone. */
    public function declinePending(string $centreId): void
    {
        $this->locked($centreId, function () use ($centreId) {
            Booking::query()->where('centre_id', $centreId)->where('status', BookingStatus::PENDING)->get()
                ->each(fn (Booking $b) => $this->end($b, BookingStatus::DECLINED, 'admin'));
        });
    }

    /** From the check-out day a stay has happened: it can't be withdrawn or cancelled any more. */
    private function assertNotOver(Booking $booking): void
    {
        $checkOut = $booking->check_in->addDays($booking->nights)->format('Y-m-d');
        if (CarbonImmutable::now(self::TZ)->format('Y-m-d') >= $checkOut) {
            throw new ApiException(ApiErrorCode::NotAccepted, 'This stay is over');
        }
    }

    /** Ends a booking that is already locked: the status, who ended it, the code gone, the event. */
    public function end(Booking $booking, string $status, string $by): void
    {
        $booking->forceFill(['status' => $status, 'ended_at' => now(), 'ended_by' => $by, 'code_secret' => null])->save();
        $this->announce($booking, $status, $by);
    }

    /**
     * Entry for everyone × nights, stay lines × nights, plus priced extras (per night ones × nights).
     * "To order" left unpriced counts nothing.
     */
    public static function total(Booking $booking): int
    {
        $entry = (int) $booking->entry_fee_tnd * $booking->people * $booking->nights;
        $stay = $entry + $booking->lines->sum(fn ($l) => $l->price_tnd * $l->quantity * $booking->nights);
        $extras = $booking->extras->sum(fn ($e) => ($e->price_tnd ?? 0) * $e->quantity * ($e->per === 'night' ? $booking->nights : 1));

        return (int) ($stay + $extras);
    }

    public function announce(Booking $booking, string $change, string $by, ?string $note = null): void
    {
        event(new BookingChanged($booking->id, $booking->centre_id, $booking->leader_id, $this->managers->ownerOf($booking->centre_id), $change, $by, $note));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function locked(string $centreId, Closure $work): mixed
    {
        return DB::transaction(function () use ($centreId, $work) {
            DB::table('centres')->where('id', $centreId)->lockForUpdate()->first() ?? throw new ApiException(ApiErrorCode::NotFound, 'No such centre');

            return $work();
        });
    }

    /** @param list<string> $from @param Closure(Booking): void $change */
    private function onBooking(Booking $booking, string $actorId, string $who, array $from, Closure $change): Booking
    {
        return $this->locked($booking->centre_id, function () use ($booking, $actorId, $who, $from, $change) {
            $booking = Booking::query()->findOrFail($booking->id);
            $allowed = $who === 'centre' ? $this->managers->ownerOf($booking->centre_id) === $actorId : $booking->leader_id === $actorId;
            if (! $allowed) {
                throw new ApiException(ApiErrorCode::Forbidden, 'This is not your booking to change');
            }
            if (! in_array($booking->status, $from, true)) {
                throw new ApiException(ApiErrorCode::NotAccepted, 'This booking is no longer open');
            }
            $change($booking);

            return $booking->fresh();
        });
    }

    /** @param list<string> $userIds */
    private function overlapping(string $centreId, array $userIds, string $checkIn, int $nights): bool
    {
        $start = CarbonImmutable::parse($checkIn);
        $end = $start->addDays($nights);

        return Booking::query()->where('centre_id', $centreId)->whereIn('status', BookingStatus::OPEN)
            ->whereHas('members', fn ($q) => $q->whereIn('user_id', $userIds))
            ->get(['check_in', 'nights'])
            ->contains(fn (Booking $b) => $b->check_in->lt($end) && $b->check_in->addDays($b->nights)->gt($start));
    }

    /** @return list<array{option_id: string, name: array, unit: string, capacity: ?int, price_tnd: int, quantity: int}> */
    private function lines(array $listing, array $input): array
    {
        $lines = [];
        foreach ($input as $line) {
            $quantity = (int) $line['quantity'];
            if ($quantity === 0) {
                continue;
            }
            $option = $listing['options'][$line['optionId']] ?? throw new ApiException(ApiErrorCode::Validation, 'Unknown option');
            $lines[] = ['option_id' => $option['id'], 'name' => $option['name'], 'unit' => $option['unit'], 'capacity' => $option['capacity'], 'price_tnd' => $option['priceTnd'], 'quantity' => $quantity];
        }
        if ($lines === []) {
            throw new ApiException(ApiErrorCode::Validation, 'Choose where you sleep');
        }

        return $lines;
    }

    /** @return list<array{extra_id: string, name: array, per: string, price_tnd: ?int, limited: bool, quantity: int}> */
    private function extras(array $listing, array $input): array
    {
        $extras = [];
        foreach ($input as $extra) {
            $found = $listing['extras'][$extra['extraId']] ?? throw new ApiException(ApiErrorCode::Validation, 'Unknown extra');
            $extras[] = ['extra_id' => $found['id'], 'name' => $found['name'], 'per' => $found['per'], 'price_tnd' => $found['priceTnd'], 'limited' => $found['limited'], 'quantity' => (int) $extra['quantity']];
        }

        return $extras;
    }

    /** People in person lines plus the capacity of the units must cover the group. */
    private function assertFits(int $people, array $lines): void
    {
        $beds = array_sum(array_map(fn ($l) => $l['unit'] === 'unit' ? $l['quantity'] * (int) $l['capacity'] : $l['quantity'], $lines));
        if ($beds < $people) {
            throw new ApiException(ApiErrorCode::GroupDoesNotFit, 'Not everyone has a place to sleep');
        }
    }

    /**
     * At ask only (the centre may still give more when accepting): no place the group would leave
     * empty, i.e. one fewer of any line still fits everyone.
     */
    private function assertNoSpare(int $people, array $lines): void
    {
        $beds = array_sum(array_map(fn ($l) => $l['unit'] === 'unit' ? $l['quantity'] * (int) $l['capacity'] : $l['quantity'], $lines));
        foreach ($lines as $line) {
            if ($beds - ($line['unit'] === 'unit' ? (int) $line['capacity'] : 1) >= $people) {
                throw new ApiException(ApiErrorCode::MorePlacesThanPeople, 'Some places would stay empty');
            }
        }
    }

    /** Every night falls in a month the centre is open (none listed = all year). @param list<int> $months */
    private function assertOpen(array $months, string $checkIn, int $nights): void
    {
        if ($months === []) {
            return;
        }
        $first = CarbonImmutable::parse($checkIn);
        for ($i = 0; $i < $nights; $i++) {
            if (! in_array($first->addDays($i)->month, $months, true)) {
                throw new ApiException(ApiErrorCode::CentreClosed, 'The centre is closed on some of these nights');
            }
        }
    }

    private function assertRoom(string $centreId, string $checkIn, int $nights, array $lines, array $extras): void
    {
        $left = $this->listing->left($centreId, $checkIn, $nights);
        // Summed per id: the same option twice must not pass twice against one "left".
        $asked = [];
        foreach ($lines as $line) {
            $asked[$line['option_id']] = ($asked[$line['option_id']] ?? 0) + $line['quantity'];
        }
        foreach ($asked as $id => $quantity) {
            if ($quantity > ($left['options'][$id] ?? 0)) {
                throw new ApiException(ApiErrorCode::NoRoom, 'Not enough room left for these nights');
            }
        }
        $extrasAsked = [];
        foreach ($extras as $extra) {
            if ($extra['limited']) {
                $extrasAsked[$extra['extra_id']] = ($extrasAsked[$extra['extra_id']] ?? 0) + $extra['quantity'];
            }
        }
        foreach ($extrasAsked as $id => $quantity) {
            // An extra the centre has since made unlimited (null) has no cap.
            $room = array_key_exists($id, $left['extras']) ? $left['extras'][$id] : 0;
            if ($room !== null && $quantity > $room) {
                throw new ApiException(ApiErrorCode::NoRoom, 'Not enough of an extra left for these nights');
            }
        }
    }
}
