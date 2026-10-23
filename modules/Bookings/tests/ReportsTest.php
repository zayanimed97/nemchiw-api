<?php

use Carbon\CarbonImmutable;
use Modules\Bookings\Actions\ResolveReport;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingReport;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('lets either side report a booking once while open', function () {
    [$booking, $token, $hedi] = acceptedStay($this);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'behaviour', 'note' => 'Rude at the gate'])->assertOk();
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'other'])->assertStatus(409);
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'unpaid'])->assertOk();
    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'other'])->assertStatus(403);
});

it('closes a booking as a centre cancellation', function () {
    [$booking, $token] = acceptedStay($this);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'other'])->assertOk();

    app(ResolveReport::class)(BookingReport::query()->sole(), 'closed_centre', 'admin-1');

    expect(Booking::query()->find($booking->id))->status->toBe('cancelled')->ended_by->toBe('centre')
        ->and(BookingReport::query()->sole()->status)->toBe('closed_centre');
});

it('closes a booking with no penalty', function () {
    [$booking, $token] = acceptedStay($this);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/reports", ['reason' => 'other'])->assertOk();

    app(ResolveReport::class)(BookingReport::query()->sole(), 'closed_no_penalty', 'admin-1');

    expect(Booking::query()->find($booking->id))->status->toBe('closed')->ended_by->toBe('admin');
});
