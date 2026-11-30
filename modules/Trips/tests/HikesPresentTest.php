<?php

use Modules\Identity\Models\User;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Tests\Factories\TripRequestFactory;
use Modules\Trails\Models\Trail;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    Trail::factory()->create(['id' => 'water-temple']);
});

function liveRouteOn(TripHike $hike, int $lengthM): TripRoute
{
    $trip = Trip::query()->findOrFail($hike->trip_id);

    return TripRoute::query()->create([
        'series_id' => $trip->series_id, 'series_hike_id' => $hike->series_hike_id, 'organiser_id' => $trip->organiser_id,
        'status' => TripRoute::LIVE, 'points' => [[10.13, 36.40, null], [10.13, 36.41, null]],
        'meeting_points' => [['lng' => 10.13, 'lat' => 36.40, 'source' => 'hand', 'label' => null, 'operator' => null, 'checkedAt' => null]],
        'length_m' => $lengthM, 'climb_m' => 420, 'recorded_at' => now(),
    ]);
}

it('lists every hike with its own route', function () {
    $momen = certified();
    $id = createWithHikes($this, $momen)->assertCreated()->json('id');
    liveRouteOn(TripHike::query()->where('trip_id', $id)->where('day', 2)->sole(), 11400);

    $this->getJson("/api/v1/trips/{$id}")
        ->assertJsonPath('activities', ['swimming', 'stargazing'])
        ->assertJsonPath('hikes.0.day', 1)
        ->assertJsonPath('hikes.0.startsAt', '2026-10-16T16:30:00.000Z')
        ->assertJsonPath('hikes.0.difficulty', 'easy')
        ->assertJsonPath('hikes.0.route', null)
        ->assertJsonPath('hikes.0.distanceM', null)
        ->assertJsonPath('hikes.1.route.lengthM', 11400)
        ->assertJsonPath('hikes.1.distanceM', 11400)
        ->assertJsonPath('hikes.1.climbM', 420)
        ->assertJsonMissingPath('route')
        ->assertJsonMissingPath('routeDetail');
});

it('shows the estimate until a route is live, in Find too', function () {
    $momen = certified();
    createWithHikes($this, $momen)->assertCreated();

    $this->getJson('/api/v1/trips')->assertJsonPath('data.0.hikes.1.distanceM', 11000)
        ->assertJsonPath('data.0.hikes.1.difficulty', 'moderate')
        ->assertJsonPath('data.0.activities', ['swimming', 'stargazing']);
});

it('gives the line to accepted campers only', function () {
    $momen = certified();
    $id = createWithHikes($this, $momen)->json('id');
    liveRouteOn(TripHike::query()->where('trip_id', $id)->where('day', 2)->sole(), 11400);
    $accepted = TripRequestFactory::new()->create(['trip_id' => $id, 'status' => 'accepted']);

    $this->withToken(tokenFor(User::find($accepted->leader_id)))->getJson("/api/v1/trips/{$id}")
        ->assertJsonPath('hikes.1.routeDetail.meetingPoints.0.source', 'hand')
        ->assertJsonPath('hikes.0.routeDetail', null);
    $this->withToken(tokenFor(tripReady()))->getJson("/api/v1/trips/{$id}")->assertJsonPath('hikes.1.routeDetail', null);
});

it('lists the series hikes with their routes for the organiser', function () {
    $momen = certified();
    $id = createWithHikes($this, $momen)->json('id');
    liveRouteOn(TripHike::query()->where('trip_id', $id)->where('day', 2)->sole(), 11400);

    $this->withToken(tokenFor($momen))->getJson('/api/v1/me/series')
        ->assertJsonPath('data.0.hikes.0.startsTime', '17:30')
        ->assertJsonPath('data.0.hikes.0.route', null)
        ->assertJsonPath('data.0.hikes.1.route.status', 'live')
        ->assertJsonMissingPath('data.0.route');
});
