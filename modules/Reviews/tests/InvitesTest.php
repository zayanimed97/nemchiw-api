<?php

use Illuminate\Support\Facades\Event;
use Modules\Reviews\Actions\SendInvites;
use Modules\Shared\Events\ReviewInviteDue;

beforeEach(fn () => Event::fake([ReviewInviteDue::class]));

/** Trip ending on 9 Oct (Tunis), two scanned campers. */
function tripEndedOnThe9th($test): array
{
    $test->travelTo('2026-10-09 10:00:00');

    return finishedTripWith($test, 2, ['ends_at' => '2026-10-09 12:00:00', 'starts_at' => '2026-10-08 08:00:00']);
}

it('invites scanned members at 09:00 the day after', function () {
    [$trip, $campers] = tripEndedOnThe9th($this);

    $this->travelTo('2026-10-10 07:59:00'); // 08:59 in Tunis
    expect(app(SendInvites::class)())->toBe(0);
    Event::assertNotDispatched(ReviewInviteDue::class);

    $this->travelTo('2026-10-10 08:00:00'); // 09:00 in Tunis
    expect(app(SendInvites::class)())->toBe(2);
    foreach ($campers as $camper) {
        Event::assertDispatched(ReviewInviteDue::class, fn (ReviewInviteDue $e) => $e->userId === $camper->id && $e->tripId === $trip->id
            && $e->placeName === ['ar' => 'عين دراهم', 'fr' => 'Aïn Draham', 'en' => 'Ain Draham']);
    }
});

it('invites once even when run twice', function () {
    tripEndedOnThe9th($this);
    $this->travelTo('2026-10-10 08:00:00');

    app(SendInvites::class)();
    expect(app(SendInvites::class)())->toBe(0);
    Event::assertDispatchedTimes(ReviewInviteDue::class, 2);
});

it('still invites later in the day', function () {
    tripEndedOnThe9th($this);

    $this->travelTo('2026-10-10 13:00:00'); // 14:00 in Tunis

    expect(app(SendInvites::class)())->toBe(2);
});

it('does not invite for trips that ended two days ago', function () {
    tripEndedOnThe9th($this);

    $this->travelTo('2026-10-11 08:00:00');

    expect(app(SendInvites::class)())->toBe(0);
});

it('uses the Tunis calendar day for late-evening ends', function () {
    $this->travelTo('2026-10-09 10:00:00');
    finishedTripWith($this, 1, ['ends_at' => '2026-10-09 23:30:00']); // 00:30 on the 10th in Tunis

    $this->travelTo('2026-10-10 08:00:00');
    expect(app(SendInvites::class)())->toBe(0);
    $this->travelTo('2026-10-11 08:00:00');
    expect(app(SendInvites::class)())->toBe(1);
});
