<?php

use Modules\Identity\Models\User;
use Modules\Organisers\Models\Organiser;
use Modules\Spots\Models\Spot;
use Modules\Trails\Models\Trail;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-11-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham']);
    Trail::factory()->create(['id' => 'water-temple']);
});

const M_PER_DEG_LAT = 111195;

function routeHost(bool $certified = true): User
{
    $user = tripReady();
    if ($certified) {
        Organiser::query()->create(['user_id' => $user->id, 'certified_at' => now(), 'public_phone' => '+21671000000']);
        giveCredits($user->id);
    }

    return $user;
}

function hikeFor(User $host, array $overrides = []): array
{
    $community = $overrides['kind'] ?? 'hike_pro';

    return test()->withToken(tokenFor($host))->postJson('/api/v1/trips', array_merge([
        'kind' => 'hike_pro', 'title' => 'Zaghouan aqueduct', 'description' => 'Up the old aqueduct.',
        'destination' => ['kind' => 'trail', 'id' => 'water-temple'],
        'meetupUrl' => 'https://maps.app.goo.gl/abc123', 'meetupAt' => '2026-11-14T05:30:00.000Z',
        'startsAt' => '2026-11-14T06:00:00.000Z', 'endsAt' => '2026-11-14T13:00:00.000Z',
        'seats' => $community === 'hike_community' ? 12 : 20, 'priceTnd' => $community === 'hike_community' ? null : 35, 'womenOnly' => false,
    ], $overrides))->assertCreated()->json();
}

/** A straight line north, one point every 100 m, `$km` long, altitude climbing 10 m per point. */
function northLine(float $km): array
{
    $points = [];
    for ($i = 0; $i <= $km * 10; $i++) {
        $points[] = [10.13, 36.40 + ($i * 100) / M_PER_DEG_LAT, 200 + 10 * $i];
    }

    return $points;
}

/** Meeting points every `$everyM` along northLine, starting at the trailhead. */
function pointsEvery(float $km, int $everyM): array
{
    $out = [];
    for ($m = 0; $m <= $km * 1000; $m += $everyM) {
        $out[] = ['lng' => 10.13, 'lat' => 36.40 + $m / M_PER_DEG_LAT, 'source' => $m === 0 ? 'hand' : 'app',
            'label' => null, 'operator' => null, 'checkedAt' => null];
    }

    return $out;
}

/** Publishes the route of the trip's first hike. */
function publish(User $host, array $trip, array $points, array $meetingPoints)
{
    $hikeId = $trip['hikes'][0]['seriesHikeId'];

    return test()->withToken(tokenFor($host))->postJson("/api/v1/hikes/{$hikeId}/route", [
        'points' => $points, 'meetingPoints' => $meetingPoints, 'recordedAt' => '2026-11-03T08:00:00.000Z',
    ]);
}

it('makes a certified organiser\'s route live on every date', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    $b = hikeFor($momen, ['seriesId' => $a['series']['id'], 'meetupAt' => '2026-11-21T05:30:00.000Z',
        'startsAt' => '2026-11-21T06:00:00.000Z', 'endsAt' => '2026-11-21T13:00:00.000Z']);

    publish($momen, $a, northLine(2), pointsEvery(2, 400))
        ->assertCreated()->assertJsonPath('status', 'live')->assertJsonPath('route.meetingPoints', 6);

    foreach ([$a['id'], $b['id']] as $id) {
        $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('hikes.0.route.status', 'live')
            ->assertJsonPath('hikes.0.route.lengthM', 2000)->assertJsonPath('hikes.0.route.climbM', 200);
    }
});

it('keeps a community host\'s route waiting for the admin', function () {
    $host = routeHost(certified: false);
    $a = hikeFor($host, ['kind' => 'hike_community']);

    publish($host, $a, northLine(1), pointsEvery(1, 500))->assertCreated()->assertJsonPath('status', 'pending');

    $this->getJson("/api/v1/trips/{$a['id']}")->assertJsonPath('hikes.0.route', null);
});

it('refuses a jump of more than a kilometre', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    $points = northLine(1);
    $points[] = [10.13, 36.40 + 2200 / M_PER_DEG_LAT, 400];

    publish($momen, $a, $points, pointsEvery(1, 500))->assertStatus(422)->assertJsonPath('code', 'route_invalid');
});

it('refuses a meeting point off the line', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    $mps = pointsEvery(1, 500);
    $mps[1]['lng'] = 10.13 + 0.001; // about 90 m east

    publish($momen, $a, northLine(1), $mps)->assertStatus(422)->assertJsonPath('code', 'route_invalid');
});

it('refuses a route with a stretch over 500 m without a meeting point', function () {
    $momen = routeHost();
    $a = hikeFor($momen);

    publish($momen, $a, northLine(3), pointsEvery(3, 3000))->assertStatus(422)->assertJsonPath('code', 'route_invalid');
});

it('takes a route for a hike inside a camping trip', function () {
    $momen = routeHost();
    $a = hikeFor($momen, ['kind' => 'camping', 'destination' => ['kind' => 'spot', 'id' => 'ain-draham'],
        'endsAt' => '2026-11-16T13:00:00.000Z', 'priceTnd' => 120,
        'hikes' => [['day' => 2, 'startsTime' => '09:00', 'endsTime' => '13:00', 'difficulty' => 'moderate']]]);

    publish($momen, $a, northLine(1), pointsEvery(1, 500))->assertCreated()->assertJsonPath('status', 'live');
    $this->getJson("/api/v1/trips/{$a['id']}")->assertJsonPath('hikes.0.day', 2)->assertJsonPath('hikes.0.route.status', 'live')
        ->assertJsonPath('hikes.0.distanceM', 1000);
});

it('replaces only the same hike\'s live route', function () {
    $momen = routeHost();
    $a = hikeFor($momen, ['kind' => 'camping', 'destination' => ['kind' => 'spot', 'id' => 'ain-draham'],
        'endsAt' => '2026-11-16T13:00:00.000Z', 'priceTnd' => 120, 'hikes' => [
            ['day' => 1, 'startsTime' => '08:00', 'endsTime' => '11:00', 'difficulty' => 'easy'],
            ['day' => 2, 'startsTime' => '09:00', 'endsTime' => '13:00', 'difficulty' => 'moderate'],
        ]]);
    publish($momen, $a, northLine(1), pointsEvery(1, 500))->assertCreated();
    $second = ['hikes' => [$a['hikes'][1]]];
    publish($momen, $second, northLine(2), pointsEvery(2, 500))->assertCreated();

    $this->getJson("/api/v1/trips/{$a['id']}")->assertJsonPath('hikes.0.route.status', 'live')
        ->assertJsonPath('hikes.1.route.status', 'live')->assertJsonPath('hikes.1.route.lengthM', 2000);
});

it('only takes a route from the organiser', function () {
    $a = hikeFor(routeHost());

    publish(routeHost(), $a, northLine(1), pointsEvery(1, 500))->assertStatus(403);
});

it('gives the route detail to accepted campers and the organiser, not to someone still asking', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    publish($momen, $a, northLine(1), pointsEvery(1, 500))->assertCreated();
    $accepted = TripRequestFactory::new()->create(['trip_id' => $a['id'], 'status' => 'accepted']);
    $pending = TripRequestFactory::new()->create(['trip_id' => $a['id'], 'status' => 'pending']);

    $going = fn ($request) => $this->withToken(tokenFor(User::find($request->leader_id)))->getJson('/api/v1/me/trips')->json('going.0');

    expect($going($accepted)['hikes'][0]['routeDetail']['meetingPoints'])->toHaveCount(3)
        ->and($going($accepted)['hikes'][0]['routeDetail']['points'])->toHaveCount(11)
        ->and($going($pending)['hikes'][0]['routeDetail'])->toBeNull();
    $this->withToken(tokenFor($momen))->getJson('/api/v1/me/trips')->assertJsonPath('hosting.0.trip.hikes.0.routeDetail.id', TripRoute::query()->sole()->id);
});

it('replaces the live route when a new one is published', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    publish($momen, $a, northLine(1), pointsEvery(1, 500));
    publish($momen, $a, northLine(2), pointsEvery(2, 500));

    expect(TripRoute::query()->where('status', 'live')->count())->toBe(1)
        ->and(TripRoute::query()->where('status', 'replaced')->count())->toBe(1);
    $this->getJson("/api/v1/trips/{$a['id']}")->assertJsonPath('hikes.0.route.lengthM', 2000);
    $this->withToken(tokenFor($momen))->getJson('/api/v1/me/series')->assertJsonPath('data.0.hikes.0.route.lengthM', 2000);
});

it('keeps serving the previous corridor until a re-recorded route has its own', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    publish($momen, $a, northLine(1), pointsEvery(1, 500));
    TripRoute::query()->sole()->forceFill(['corridor_hash' => str_repeat('a', 64)])->save();
    publish($momen, $a, northLine(2), pointsEvery(2, 500));

    $this->withToken(tokenFor($momen))->getJson('/api/v1/me/trips')
        ->assertJsonPath('hosting.0.trip.hikes.0.routeDetail.corridorUrl', url('/media/corridors/'.str_repeat('a', 64).'.pmtiles'));
});

it('sends the route line only for dates within a week', function () {
    $momen = routeHost();
    $a = hikeFor($momen);
    hikeFor($momen, ['seriesId' => $a['series']['id'], 'meetupAt' => '2026-12-05T05:30:00.000Z',
        'startsAt' => '2026-12-05T06:00:00.000Z', 'endsAt' => '2026-12-05T13:00:00.000Z']);
    publish($momen, $a, northLine(1), pointsEvery(1, 500));

    $hosting = collect($this->withToken(tokenFor($momen))->getJson('/api/v1/me/trips')->json('hosting'));

    expect($hosting->firstWhere('trip.startsAt', '2026-11-14T06:00:00.000Z')['trip']['hikes'][0]['routeDetail'])->not->toBeNull()
        ->and($hosting->firstWhere('trip.startsAt', '2026-12-05T06:00:00.000Z')['trip']['hikes'][0]['routeDetail'])->toBeNull()
        ->and($hosting->firstWhere('trip.startsAt', '2026-12-05T06:00:00.000Z')['trip']['hikes'][0]['route']['status'])->toBe('live');
});

it('retires an older pending route when a newer one is published', function () {
    $host = routeHost(certified: false);
    $a = hikeFor($host, ['kind' => 'hike_community']);
    publish($host, $a, northLine(1), pointsEvery(1, 500));
    publish($host, $a, northLine(2), pointsEvery(2, 500));

    expect(TripRoute::query()->where('status', 'pending')->count())->toBe(1)
        ->and(TripRoute::query()->where('status', 'pending')->sole()->length_m)->toBe(2000);
});
