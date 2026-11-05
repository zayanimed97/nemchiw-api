<?php

use Illuminate\Support\Facades\Event;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Support\EventCodec;
use Modules\Shared\Events\SafetyEventStored;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('keeps a member\'s event once and tells the others', function () {
    Event::fake([SafetyEventStored::class]);
    [$network, $organiser, [$amira, $yasmine]] = safetyTrip($this, 2);
    $raise = safetyEvent($network, 2, ['id' => '0102030405060708', 'target' => 1]);

    $this->withToken(tokenFor($yasmine))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$raise]])
        ->assertOk()->assertJsonPath('stored', 1);
    // The same event again, carried by another phone: still one.
    $this->withToken(tokenFor($organiser))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$raise]])
        ->assertOk()->assertJsonPath('stored', 0);

    $this->assertDatabaseCount('safety_events', 1);
    $this->assertDatabaseHas('safety_events', ['id' => '0102030405060708', 'kind' => 1, 'author_index' => 2, 'target_index' => 1, 'uploaded_by' => $yasmine->id]);
    Event::assertDispatchedTimes(SafetyEventStored::class, 1);
    Event::assertDispatched(SafetyEventStored::class, fn (SafetyEventStored $e) => $e->networkId === $network->id
        && $e->kind === 1 && $e->event === $raise
        && $e->recipientIds === [$organiser->id, $amira->id]
        && $e->targetName === $amira->first_name && $e->authorName === $yasmine->first_name);
});

it('skips an event whose member MAC is not its author\'s', function () {
    Event::fake([SafetyEventStored::class]);
    [$network, , [$amira, $yasmine]] = safetyTrip($this, 2);
    // Signed with Amira's secret but claims Yasmine (index 2) as its author.
    $member = SafetyMember::query()->where(['network_id' => $network->id, 'member_index' => 1])->sole();
    $forged = base64_encode(EventCodec::encode(
        ['id' => '0909090909090909', 'kind' => 1, 'author' => 2, 'target' => 1, 'ref' => str_repeat('0', 16), 'at' => now()->getTimestamp(), 'text' => null],
        base64_decode($network->key), base64_decode($member->secretOrNew()), $network->id,
    ));

    $this->withToken(tokenFor($amira))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$forged, 'bm90LWFuLWV2ZW50']])
        ->assertOk()->assertJsonPath('stored', 0);

    $this->assertDatabaseCount('safety_events', 0);
    Event::assertNotDispatched(SafetyEventStored::class);
});

it('skips an event from the future and refuses a non-member', function () {
    [$network, , [$amira]] = safetyTrip($this, 1);
    $future = safetyEvent($network, 1, ['at' => now()->addMinutes(6)->getTimestamp()]);

    $this->withToken(tokenFor($amira))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$future]])
        ->assertOk()->assertJsonPath('stored', 0);
    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$future]])
        ->assertForbidden();
});

it('gives members every event of the network, oldest first', function () {
    [$network, $organiser, [$amira, $yasmine]] = safetyTrip($this, 2);
    $raise = safetyEvent($network, 2, ['id' => '0102030405060708', 'at' => now()->getTimestamp()]);
    $request = safetyEvent($network, 2, ['id' => '1112131415161718', 'kind' => 3, 'ref' => '0102030405060708', 'at' => now()->addSecond()->getTimestamp(), 'text' => 'ضمادات']);
    $this->withToken(tokenFor($yasmine))->postJson("/api/v1/safety/{$network->id}/events", ['events' => [$request, $raise]])->assertOk();

    $this->withToken(tokenFor($amira))->getJson("/api/v1/safety/{$network->id}/events")
        ->assertOk()->assertJsonPath('data', [$raise, $request]);
});
