<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\HikeWindowOpening;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-17 07:00:00'));

/** A camping trip with a hike starting `$inMinutes` from now, and one scanned camper. */
function hikeSoon(int $inMinutes, array $trip = []): array
{
    $t = TripFactory::new()->create(array_merge(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()], $trip));
    $hike = TripHike::query()->create(['trip_id' => $t->id, 'series_hike_id' => (string) \Illuminate\Support\Str::ulid(), 'day' => 2,
        'starts_at' => now()->addMinutes($inMinutes), 'ends_at' => now()->addMinutes($inMinutes + 240), 'difficulty' => 'easy']);
    $joined = TripRequestFactory::new()->joined()->forTrip($t)->create();
    TripRequestFactory::new()->forTrip($t)->create(['status' => 'accepted']); // not scanned: not woken

    return [$t, $hike, $joined];
}

it('wakes the phones once, inside the hour before the hike (its window)', function () {
    Event::fake([HikeWindowOpening::class]);
    [$trip, $hike, $joined] = hikeSoon(58);
    hikeSoon(65); // the window hasn't opened: the phone would find nothing to record

    $this->artisan('hikes:wake')->assertSuccessful();
    $this->artisan('hikes:wake')->assertSuccessful();

    Event::assertDispatchedTimes(HikeWindowOpening::class, 1);
    Event::assertDispatched(HikeWindowOpening::class, fn (HikeWindowOpening $e) => $e->tripId === $trip->id
        && collect($e->userIds)->sort()->values()->all() === collect([$trip->organiser_id, $joined->leader_id])->sort()->values()->all());
    expect($hike->fresh()->woken_at)->not->toBeNull();
});

it('skips cancelled trips and hikes already started', function () {
    Event::fake([HikeWindowOpening::class]);
    hikeSoon(30, ['status' => 'cancelled']);
    hikeSoon(-10);

    $this->artisan('hikes:wake')->assertSuccessful();

    Event::assertNotDispatched(HikeWindowOpening::class);
});

it('sends a silent push naming the trip', function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    [$trip, , $joined] = hikeSoon(60);
    PushToken::query()->create(['user_id' => $joined->leader_id, 'token' => 'ExponentPushToken[x]', 'platform' => 'ios', 'locale' => 'en', 'last_seen_at' => now()]);

    $this->artisan('hikes:wake')->assertSuccessful();

    $push = Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', 'ExponentPushToken[x]')->first();
    expect($push)->toMatchArray(['_contentAvailable' => true, 'data' => ['type' => 'hike_window', 'tripId' => $trip->id]])
        ->and($push)->not->toHaveKeys(['title', 'body']);
});
