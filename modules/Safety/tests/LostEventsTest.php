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

it('refuses a path for a lost that is not open, and a second lost while one is open', function () {
    $this->travelTo('2026-10-10 10:00:00');
    [$network, $organiser, [$amira]] = safetyTrip($this, 2);
    $at = now()->getTimestamp();
    $path = fn (string $ref, int $t) => safetyEvent($network, 1, ['kind' => 9, 'target' => 1, 'ref' => $ref, 'at' => $t, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']);

    // A path for a lost nobody raised.
    uploadLostEvents($network, $amira, [$path('9999999999999999', $at)])->assertJsonPath('stored', 0);

    uploadLostEvents($network, $amira, [
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1, 'at' => $at]),
        safetyEvent($network, 1, ['id' => '7272727272727272', 'kind' => 7, 'target' => 1, 'at' => $at + 10]),
    ])->assertJsonPath('stored', 1);

    uploadLostEvents($network, $organiser, [safetyEvent($network, 0, ['kind' => 8, 'target' => 1, 'ref' => LOST_ID, 'at' => $at + 20])]);
    // After Found: no more path.
    uploadLostEvents($network, $amira, [$path(LOST_ID, $at + 30)])->assertJsonPath('stored', 0);

    expect(SafetyEvent::query()->orderBy('kind')->pluck('kind')->all())->toBe([7, 8]);
});

it('keeps a path sent in the same second as its lost, whatever the ids', function () {
    $this->travelTo('2026-10-10 10:00:00');
    [$network, , [$amira]] = safetyTrip($this, 2);
    $at = now()->getTimestamp();
    uploadLostEvents($network, $amira, [
        safetyEvent($network, 1, ['id' => '0000000000000001', 'kind' => 9, 'target' => 1, 'ref' => LOST_ID, 'at' => $at, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']),
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1, 'at' => $at]),
    ])->assertJsonPath('stored', 2);
});

it('keeps lost and path in one batch whatever their order', function () {
    $this->travelTo('2026-10-10 10:00:00');
    [$network, , [$amira]] = safetyTrip($this, 2);
    $at = now()->getTimestamp();
    uploadLostEvents($network, $amira, [
        safetyEvent($network, 1, ['kind' => 9, 'target' => 1, 'ref' => LOST_ID, 'at' => $at + 5, 'text' => 'AAA2s0MAEAAAJp3__wAQAAU']),
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1, 'at' => $at]),
    ])->assertJsonPath('stored', 2);
});

it('never rings the group for someone already found when lost and found arrive together', function () {
    Event::fake([SafetyEventStored::class]);
    $this->travelTo('2026-10-10 10:00:00');
    [$network, $organiser, [$amira]] = safetyTrip($this, 2);
    $at = now()->getTimestamp();

    uploadLostEvents($network, $organiser, [
        safetyEvent($network, 1, ['id' => LOST_ID, 'kind' => 7, 'target' => 1, 'at' => $at]),
        safetyEvent($network, 0, ['kind' => 8, 'target' => 1, 'ref' => LOST_ID, 'at' => $at + 60]),
    ])->assertJsonPath('stored', 2);

    Event::assertNotDispatched(SafetyEventStored::class, fn (SafetyEventStored $e) => $e->kind === 7);
    Event::assertDispatched(SafetyEventStored::class, fn (SafetyEventStored $e) => $e->kind === 8);
});
