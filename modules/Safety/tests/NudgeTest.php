<?php

use Illuminate\Support\Facades\Event;
use Modules\Safety\Actions\SendNudges;
use Modules\Shared\Events\SafetyNudgeDue;

it('nudges a phone heard before and quiet for 30 minutes, at most every 2 hours', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    carried($network, $amira->id, 1, ['hasData' => true]);
    Event::fake([SafetyNudgeDue::class]);

    $this->travelTo(now()->addMinutes(29));
    app(SendNudges::class)();
    Event::assertNotDispatched(SafetyNudgeDue::class);

    $this->travelTo(now()->addMinutes(2));
    app(SendNudges::class)();
    app(SendNudges::class)();
    Event::assertDispatchedTimes(SafetyNudgeDue::class, 1);
    Event::assertDispatched(SafetyNudgeDue::class, fn ($e) => $e->userId === $amira->id && $e->networkId === $network->id);

    $this->travelTo(now()->addHours(2)->addMinute());
    app(SendNudges::class)();
    Event::assertDispatchedTimes(SafetyNudgeDue::class, 2);
});
