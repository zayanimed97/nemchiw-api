<?php

use Modules\Identity\Models\User;
use Modules\Organisers\Models\Organiser;
use Modules\Spots\Models\Spot;
use Modules\Trails\Models\Trail;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-11-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    Trail::factory()->create(['id' => 'water-temple']);
});

function organiserForSeries(): User
{
    $user = tripReady();
    Organiser::query()->create(['user_id' => $user->id, 'certified_at' => now(), 'public_phone' => '+21671000000']);
    giveCredits($user->id);

    return $user;
}

function hikePayload(array $overrides = []): array
{
    return array_merge([
        'kind' => 'hike_pro', 'title' => 'Zaghouan aqueduct', 'description' => 'Up the old aqueduct.',
        'destination' => ['kind' => 'trail', 'id' => 'water-temple'],
        'meetupUrl' => 'https://maps.app.goo.gl/abc123', 'meetupAt' => '2026-11-14T05:30:00.000Z',
        'startsAt' => '2026-11-14T06:00:00.000Z', 'endsAt' => '2026-11-14T13:00:00.000Z',
        'seats' => 20, 'priceTnd' => 35, 'womenOnly' => false,
    ], $overrides);
}

function aDate(string $day): array
{
    return ['meetupAt' => "{$day}T05:30:00.000Z", 'startsAt' => "{$day}T06:00:00.000Z", 'endsAt' => "{$day}T13:00:00.000Z"];
}

it('makes a series for a new trip, with a note for the date', function () {
    $momen = organiserForSeries();

    $trip = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload(['note' => 'Bring 2 litres of water']))
        ->assertCreated()->assertJsonPath('note', 'Bring 2 litres of water');

    $series = TripSeries::query()->sole();
    expect($series->organiser_id)->toBe($momen->id)->and($series->title)->toBe('Zaghouan aqueduct');
    $trip->assertJsonPath('series.id', $series->id)->assertJsonPath('series.dates', []);
});

it('adds a date to a series, copying what the series holds', function () {
    $momen = organiserForSeries();
    $first = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload())->json();

    $second = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload(aDate('2026-11-21') + [
        'seriesId' => $first['series']['id'], 'title' => 'Ignored', 'seats' => 14,
    ]))->assertCreated();

    $second->assertJsonPath('title', 'Zaghouan aqueduct')->assertJsonPath('seats', 14)
        ->assertJsonPath('series.id', $first['series']['id']);
    $this->getJson("/api/v1/trips/{$first['id']}")
        ->assertJsonPath('series.dates.0.tripId', $second->json('id'))
        ->assertJsonPath('series.dates.0.startsAt', '2026-11-21T06:00:00.000Z');
});

it('refuses a date on someone else\'s series', function () {
    $first = $this->withToken(tokenFor(organiserForSeries()))->postJson('/api/v1/trips', hikePayload())->json();

    $this->withToken(tokenFor(organiserForSeries()))->postJson('/api/v1/trips', hikePayload(aDate('2026-11-21') + ['seriesId' => $first['series']['id']]))
        ->assertStatus(403);
});

it('changes future dates with no accepted camper when the series changes', function () {
    $momen = organiserForSeries();
    $a = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload())->json();
    $b = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload(aDate('2026-11-21') + ['seriesId' => $a['series']['id']]))->json();
    TripRequestFactory::new()->create(['trip_id' => $a['id'], 'status' => 'accepted']);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/series/{$a['series']['id']}", ['title' => 'Aqueduct and temple'])
        ->assertOk()->assertJsonPath('title', 'Aqueduct and temple');

    expect(Trip::find($b['id'])->title)->toBe('Aqueduct and temple')
        ->and(Trip::find($a['id'])->title)->toBe('Zaghouan aqueduct');
});

it('only lets the organiser change the series', function () {
    $a = $this->withToken(tokenFor(organiserForSeries()))->postJson('/api/v1/trips', hikePayload())->json();

    $this->withToken(tokenFor(organiserForSeries()))->postJson("/api/v1/series/{$a['series']['id']}", ['title' => 'Mine now'])->assertStatus(403);
});

it('locks the price and women-only of a date once a camper is accepted', function () {
    $momen = organiserForSeries();
    $a = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload())->json();
    TripRequestFactory::new()->create(['trip_id' => $a['id'], 'status' => 'accepted']);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$a['id']}", ['priceTnd' => 40])
        ->assertStatus(409)->assertJsonPath('code', 'trip_locked');
    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$a['id']}", ['womenOnly' => true])
        ->assertStatus(409)->assertJsonPath('code', 'trip_locked');
    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$a['id']}", ['seats' => 18])->assertOk();
});

it('lists my series with their dates', function () {
    $momen = organiserForSeries();
    $a = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload())->json();
    $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikePayload(aDate('2026-11-21') + ['seriesId' => $a['series']['id']]));

    $this->withToken(tokenFor($momen))->getJson('/api/v1/me/series')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Zaghouan aqueduct')
        ->assertJsonPath('data.0.description', 'Up the old aqueduct.')
        ->assertJsonCount(2, 'data.0.dates')
        ->assertJsonPath('data.0.route', null);
});

it('gives every trip from before series a series of its own', function () {
    $old = TripFactory::new()->create(['series_id' => null, 'title' => 'Old trip']);

    TripSeries::backfill();

    $series = TripSeries::find($old->fresh()->series_id);
    expect($series)->not->toBeNull()->and($series->title)->toBe('Old trip')
        ->and($series->organiser_id)->toBe($old->organiser_id);
});

it('backfills more trips than one chunk', function () {
    TripFactory::new()->count(1205)->create(['series_id' => null]);

    TripSeries::backfill();

    expect(Trip::query()->whereNull('series_id')->count())->toBe(0);
});
