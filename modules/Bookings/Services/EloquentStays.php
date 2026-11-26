<?php

namespace Modules\Bookings\Services;

use Carbon\CarbonImmutable;
use Modules\Bookings\Contracts\Stays;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingMember;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Identity\Contracts\People;
use Modules\Trips\Contracts\TripRequests;

final class EloquentStays implements Stays
{
    public function __construct(private readonly StayPresenter $presenter, private readonly People $people) {}

    public function historyOf(string $userId): array
    {
        $withdrawals = Booking::query()->where('leader_id', $userId)->where('status', BookingStatus::WITHDRAWN)
            ->where('after_changes', false)
            ->groupBy('withdrawn_from')->selectRaw('withdrawn_from, count(*) as n')->pluck('n', 'withdrawn_from');

        return [
            'staysJoined' => BookingMember::query()->where('user_id', $userId)->whereNotNull('scanned_at')->count(),
            'withdrawals' => [
                'pending' => (int) ($withdrawals['pending'] ?? 0),
                'accepted' => (int) ($withdrawals['accepted'] ?? 0),
                'joined' => (int) ($withdrawals['joined'] ?? 0),
            ],
        ];
    }

    public function campsOf(string $userId): int
    {
        return Booking::query()->where('status', BookingStatus::JOINED)
            ->whereHas('members', fn ($q) => $q->where('user_id', $userId)->whereNotNull('scanned_at'))
            ->get(['check_in', 'nights'])
            ->filter(fn (Booking $b) => self::checkedOut($b))
            ->count();
    }

    public function hostedFor(string $centreId): array
    {
        $since = now()->subDays((int) config('bookings.details_days'));
        $bookings = Booking::query()->where('centre_id', $centreId)
            ->where(fn ($q) => $q->whereIn('status', BookingStatus::OPEN)->orWhere('ended_at', '>=', $since))
            ->with(['lines', 'extras', 'members'])->orderBy('check_in')->orderBy('created_at')->get();
        $userIds = $bookings->flatMap(fn (Booking $b) => $b->members->pluck('user_id'))->unique()->values()->all();
        $profiles = $this->people->publicProfiles($userIds);
        $scannedLeaders = $bookings->filter(fn (Booking $b) => $this->detailsVisible($b))->pluck('leader_id')->unique()->values()->all();
        $details = $scannedLeaders === [] ? [] : $this->people->participantDetailsFor($scannedLeaders);

        return $bookings->map(function (Booking $b) use ($profiles, $details) {
            $private = $this->detailsVisible($b) ? ($details[$b->leader_id] ?? null) : null;

            return [
                ...$this->presenter->booking($b),
                'camper' => $profiles[$b->leader_id] ?? null,
                'members' => $b->members->where('user_id', '!=', $b->leader_id)->map(fn ($m) => $profiles[$m->user_id] ?? null)->filter()->values()->all(),
                'history' => app(TripRequests::class)->camperHistory($b->leader_id),
                'codeSecret' => $b->status === BookingStatus::ACCEPTED ? $b->code_secret : null,
                // The booker's private details, not medical info, until 14 days after check-out.
                'bookerDetails' => $private === null ? null : array_diff_key($private, ['medicalInfo' => true]),
            ];
        })->values()->all();
    }

    public function recordFor(string $centreId): array
    {
        $finished = Booking::query()->where('centre_id', $centreId)->where('status', BookingStatus::JOINED)->get(['check_in', 'nights', 'people'])
            ->filter(fn (Booking $b) => self::checkedOut($b));

        return [
            'staysHosted' => $finished->count(),
            'campersHosted' => (int) $finished->sum('people'),
            'cancelled' => Booking::query()->where('centre_id', $centreId)->where('status', BookingStatus::CANCELLED)->where('ended_by', 'centre')->count(),
        ];
    }

    /** Check-out day reached, in Tunis calendar days (dates compared as dates, not instants). */
    public static function checkedOut(Booking $b): bool
    {
        return $b->check_in->addDays($b->nights)->format('Y-m-d') <= CarbonImmutable::now('Africa/Tunis')->format('Y-m-d');
    }

    private function detailsVisible(Booking $b): bool
    {
        $scanned = $b->members->contains(fn ($m) => $m->scanned_at !== null);
        $until = $b->check_in->addDays($b->nights + (int) config('bookings.details_days'))->format('Y-m-d');

        return $scanned && $until > CarbonImmutable::now('Africa/Tunis')->format('Y-m-d');
    }

    public function partyBusy(string $partyId): bool
    {
        return Booking::query()->where('party_id', $partyId)->whereIn('status', BookingStatus::OPEN)->exists();
    }

    public function conversationContext(string $bookingId): ?array
    {
        $booking = Booking::query()->with('members')->find($bookingId);
        if ($booking === null) {
            return null;
        }
        $centre = app(CentreListing::class)->listing($booking->centre_id);
        $from = $centre['checkinFrom'] ?? '14:00';

        return [
            'centreName' => (string) ($centre['name']['en'] ?? $centre['name']['fr'] ?? $centre['name']['ar'] ?? ''),
            'startsAt' => CarbonImmutable::parse($booking->check_in->format('Y-m-d').' '.$from, 'Africa/Tunis')->utc()->toIso8601String(),
            'leaderId' => $booking->leader_id,
            'memberIds' => $booking->members->pluck('user_id')->all(),
            'checkOut' => $booking->check_in->addDays($booking->nights)->format('Y-m-d'),
            'people' => $booking->people,
            'nights' => $booking->nights,
        ];
    }

    public function scanned(string $bookingId): ?array
    {
        $booking = Booking::query()->with('members')->find($bookingId);
        $at = $booking?->members->pluck('scanned_at')->filter()->min();
        if ($booking === null || $at === null) {
            return null;
        }

        return [
            'centreId' => $booking->centre_id,
            'ownerId' => app(CentreManagers::class)->ownerOf($booking->centre_id),
            'leaderId' => $booking->leader_id,
            'totalTnd' => (int) $booking->total_tnd,
            'scannedAt' => $at->toIso8601String(),
        ];
    }

    public function billingLabel(string $bookingId): ?array
    {
        $booking = Booking::query()->find($bookingId);
        if ($booking === null) {
            return null;
        }
        $name = $this->people->publicProfiles([$booking->leader_id])[$booking->leader_id]['firstName'] ?? '';

        return [
            'title' => trim("{$name} · {$booking->people}", ' ·'),
            'startsAt' => $booking->check_in->format('Y-m-d'),
            'endsAt' => $booking->check_in->addDays($booking->nights)->format('Y-m-d'),
        ];
    }

    public function reviewable(string $bookingId, string $userId): ?array
    {
        $booking = Booking::query()->where('status', BookingStatus::JOINED)
            ->whereHas('members', fn ($q) => $q->where('user_id', $userId)->whereNotNull('scanned_at'))->find($bookingId);
        if ($booking === null || ! self::checkedOut($booking)) {
            return null;
        }
        $centre = app(CentreListing::class)->listing($booking->centre_id);

        return [
            'bookingId' => $booking->id,
            'placeKind' => 'centre',
            'placeId' => $booking->centre_id,
            'placeName' => $centre['name'] ?? [],
            'endsAt' => self::checkOutAt($booking, $centre['checkoutBy'] ?? null)->toIso8601String(),
        ];
    }

    public function finishedCheckingOutBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Booking::query()->where('status', BookingStatus::JOINED)->with('members')->get()
            ->filter(function (Booking $b) use ($from, $to) {
                $out = $b->check_in->addDays($b->nights)->format('Y-m-d');

                return $out >= $from->format('Y-m-d') && $out < $to->format('Y-m-d');
            })
            ->map(fn (Booking $b) => [
                'bookingId' => $b->id,
                'memberIds' => $b->members->whereNotNull('scanned_at')->pluck('user_id')->values()->all(),
                'placeName' => app(CentreListing::class)->listing($b->centre_id)['name'] ?? [],
            ])->values()->all();
    }

    public function statusesOf(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }

        return Booking::query()->whereIn('id', $bookingIds)->pluck('status', 'id')->all();
    }

    public function wentTo(string $centreId): int
    {
        return $this->recordFor($centreId)['campersHosted'];
    }

    public function safetyContext(string $bookingId): ?array
    {
        $booking = Booking::query()->with('members')->find($bookingId);
        if ($booking === null) {
            return null;
        }
        $centre = app(CentreListing::class)->listing($booking->centre_id) ?? [];

        return [
            'centreId' => $booking->centre_id,
            'managerId' => $centre['ownerId'] ?? null,
            'centreName' => $centre['name'] ?? [],
            'centrePhone' => $centre['phone'] ?? null,
            'latitude' => isset($centre['latitude']) ? (float) $centre['latitude'] : null,
            'longitude' => isset($centre['longitude']) ? (float) $centre['longitude'] : null,
            'startsAt' => CarbonImmutable::parse($booking->check_in->format('Y-m-d').' '.($centre['checkinFrom'] ?? '14:00'), 'Africa/Tunis')->toIso8601String(),
            'endsAt' => self::checkOutAt($booking, $centre['checkoutBy'] ?? null)->toIso8601String(),
            'memberIds' => $booking->members->whereNotNull('scanned_at')->sortBy('scanned_at')->pluck('user_id')->values()->all(),
        ];
    }

    /** Check-out day at the centre's check-out time (noon when it gives none), Tunis. */
    private static function checkOutAt(Booking $b, ?string $checkoutBy): CarbonImmutable
    {
        return CarbonImmutable::parse($b->check_in->addDays($b->nights)->format('Y-m-d').' '.($checkoutBy ?? '12:00'), 'Africa/Tunis');
    }
}
