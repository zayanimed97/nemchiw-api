<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Shared\Events\BookingChanged;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('scans days before check-in when paid in advance', function () {
    Event::fake([BookingChanged::class]);
    [$booking, $token] = acceptedStay($this);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])
        ->assertOk()->assertJsonPath('booking.status', 'joined')
        ->assertJsonPath('safety.phone', '+21698123456')
        ->assertJsonPath('safety.checkIn', '2026-11-06');

    Event::assertDispatched(BookingChanged::class, fn ($e) => $e->change === 'scanned');
});

it('refuses a scan after the check-in day', function () {
    [$booking, $token] = acceptedStay($this);
    $code = null;
    $this->travelTo(CarbonImmutable::parse('2026-11-07 00:00:01', 'Africa/Tunis'));
    $code = stayCode($booking);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => $code])
        ->assertStatus(409)->assertJsonPath('code', 'scan_window_over');
});

it('locks after five wrong codes', function () {
    [$booking, $token] = acceptedStay($this);
    foreach (range(1, 5) as $i) {
        $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => '000000'])->assertStatus(422);
    }

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])
        ->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

it('refuses someone not on the booking', function () {
    [$booking] = acceptedStay($this);

    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertStatus(403);
});
