<?php

use Modules\Identity\Models\User;
use Modules\Trips\Contracts\TripRequests;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

/** A joined request on a trip with the leader and any extra scanned members. */
function scannedOn($trip, User $leader, array $others = [], bool $scanned = true): void
{
    $request = TripRequestFactory::new()->joined()->forTrip($trip)->create(['leader_id' => $leader->id]);
    foreach ($others as $user) {
        TripRequestMember::query()->create(['request_id' => $request->id, 'user_id' => $user->id, 'scanned_at' => now()]);
    }
    if (! $scanned) {
        TripRequestMember::query()->where('request_id', $request->id)->update(['scanned_at' => null]);
    }
}

it('lists trips both people were scanned on', function () {
    $a = tripReady();
    $b = tripReady();
    $c = User::factory()->create(['first_name' => 'Chaima']);
    $d = tripReady();
    $shared = TripFactory::new()->create(['title' => 'Zaghouan hike', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(5)]);
    scannedOn($shared, $a, [$b]);
    scannedOn($shared, $c); // another request of the same trip
    $other = TripFactory::new()->create(['title' => 'Only asked']);
    scannedOn($other, $a);
    TripRequestFactory::new()->forTrip($other)->create(['leader_id' => $b->id]); // pending, not scanned

    $trips = app(TripRequests::class)->sharedTrips($a->id, $b->id);

    expect($trips)->toHaveCount(1)
        ->and($trips[0]['tripId'])->toBe($shared->id)
        ->and($trips[0]['title'])->toBe('Zaghouan hike')
        ->and($trips[0]['place'])->toBe('Ain Draham')
        ->and($trips[0]['cover'])->toBeNull()
        ->and($trips[0]['others'])->toBe(1)
        ->and($trips[0]['otherName'])->toBe('Chaima');
    expect($d)->not->toBeNull();
});

it('counts shared trips for many people at once', function () {
    $a = tripReady();
    $b = tripReady();
    $c = tripReady();
    $d = tripReady();
    $one = TripFactory::new()->create();
    $two = TripFactory::new()->create();
    scannedOn($one, $a, [$b, $c]);
    scannedOn($two, $a, [$b]);

    $counts = app(TripRequests::class)->sharedTripCounts($a->id, [$b->id, $c->id, $d->id]);

    expect($counts)->toBe([$b->id => 2, $c->id => 1, $d->id => 0]);
    expect(app(TripRequests::class)->sharedTripCounts($a->id, []))->toBe([]);
});
