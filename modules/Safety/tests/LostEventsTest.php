<?php

use Illuminate\Support\Facades\Event;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\StoreEvents;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMessage;
use Modules\Shared\Events\SafetyEventStored;

const LOST_ID = '7171717171717171';

function uploadLostEvents($network, $user, array $events)
{
    return test()->withToken(tokenFor($user))->postJson("/api/v1/safety/{$network->id}/events", ['events' => $events]);
}

it('keeps lost and its path only from the hiker themselves; found from anyone', function () {
    Event::fake([SafetyEventStored::class]);
    $this->travelTo('2026-10-10 10:00:00');
    [$network, $organiser, [$amira, $yasmine]] = safetyTrip($this, 2);

    // Yasmine can't say Amira is lost, nor send a path for her.
    uploadLostEvents($network, $yasmine, [
        safetyEvent($network, 2, ['kind' => 7, 'target' => 1]),
        safetyEvent($network, 2, ['kind' => 9, 'target' => 1, 'ref' => LOST_ID, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']),
    ])->assertOk()->assertJsonPath('stored', 0);

    uploadLostEvents($network, $amira, [
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1]),
        safetyEvent($network, 1, ['kind' => 9, 'target' => 1, 'ref' => LOST_ID, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']),
    ])->assertOk()->assertJsonPath('stored', 2);

    uploadLostEvents($network, $organiser, [safetyEvent($network, 0, ['kind' => 8, 'target' => 1, 'ref' => LOST_ID])])
        ->assertOk()->assertJsonPath('stored', 1);

    expect(SafetyEvent::query()->orderBy('kind')->pluck('kind')->all())->toBe([7, 8, 9]);
    Event::assertDispatched(SafetyEventStored::class, fn (SafetyEventStored $e) => $e->kind === 7 && $e->recipientIds === [$organiser->id, $yasmine->id]);
});

it('never sends WhatsApp for lost or found', function () {
    [$network, $organiser, [$amira]] = runningTrip($this, 2);
    SafetyMessage::query()->delete();

    app(StoreEvents::class)($network, $amira->id, [safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1])]);
    app(StoreEvents::class)($network, $organiser->id, [safetyEvent($network, 0, ['kind' => 8, 'target' => 1, 'ref' => LOST_ID, 'at' => now()->addMinute()->getTimestamp()])]);

    expect(SafetyMessage::query()->where('direction', 'out')->count())->toBe(0);
});

it('lets shared paths go when the network closes, and keeps the rest', function () {
    [$network, , [$amira]] = runningTrip($this, 1);
    app(StoreEvents::class)($network, $amira->id, [
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1]),
        safetyEvent($network, 1, ['kind' => 9, 'target' => 1, 'ref' => LOST_ID, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']),
    ]);

    app(CloseEndedNetworks::class)();
    expect(SafetyEvent::query()->where('kind', 9)->count())->toBe(1); // still open

    $network->update(['ends_at' => now()->subMinute()]);
    app(CloseEndedNetworks::class)();
    expect(SafetyEvent::query()->pluck('kind')->all())->toBe([7]);
});
