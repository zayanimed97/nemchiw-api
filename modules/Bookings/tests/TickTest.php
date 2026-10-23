<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\Actions\Tick;
use Modules\Bookings\Models\Booking;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\StayReminderDue;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('lapses pending and unscanned bookings once the check-in day is over in Tunis', function () {
    Event::fake([BookingChanged::class]);
    [$booking] = acceptedStay($this);
    $asked = Booking::query()->create([
        'centre_id' => 'pins-de-tabarka', 'leader_id' => tripReady()->id, 'check_in' => '2026-11-06', 'nights' => 1, 'people' => 1, 'status' => 'pending',
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-11-06 22:59:59', 'UTC')); // 23:59:59 in Tunis
    app(Tick::class)();
    expect($booking->fresh()->status)->toBe('accepted')->and($asked->fresh()->status)->toBe('pending');

    $this->travelTo(CarbonImmutable::parse('2026-11-06 23:00:00', 'UTC')); // midnight in Tunis
    app(Tick::class)();
    expect($booking->fresh())->status->toBe('lapsed')->ended_by->toBe('system')
        ->and($asked->fresh()->status)->toBe('lapsed');
    Event::assertDispatched(BookingChanged::class, fn ($e) => $e->change === 'lapsed' && $e->by === 'system');
});

it('reminds accepted stays once, the evening before', function () {
    Event::fake([StayReminderDue::class]);
    [$booking] = acceptedStay($this);

    $this->travelTo(CarbonImmutable::parse('2026-11-05 17:59', 'Africa/Tunis'));
    app(Tick::class)();
    Event::assertNotDispatched(StayReminderDue::class);

    $this->travelTo(CarbonImmutable::parse('2026-11-05 18:10', 'Africa/Tunis'));
    app(Tick::class)();
    app(Tick::class)();
    Event::assertDispatchedTimes(StayReminderDue::class, 1);
});
