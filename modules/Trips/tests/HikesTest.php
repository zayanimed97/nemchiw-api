<?php

use Modules\Chat\Models\Message;
use Modules\Identity\Models\User;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRequest;
use Modules\Trails\Models\Trail;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    Trail::factory()->create(['id' => 'water-temple']);
});

/** Fri 16 Oct 17:00 to Sun 18 Oct 14:00 Tunis: three days. */
function hikesPayload(array $overrides = []): array
{
    return campingPayload(array_merge([
        'hikes' => [
            ['day' => 1, 'startsTime' => '17:30', 'endsTime' => '19:00', 'difficulty' => 'easy'],
            ['day' => 2, 'startsTime' => '09:00', 'endsTime' => '14:00', 'difficulty' => 'moderate', 'distanceM' => 11000, 'climbM' => 450],
        ],
        'activities' => ['swimming', 'stargazing'],
    ], $overrides));
}

function createWithHikes($test, User $momen, array $overrides = [])
{
    return $test->withToken(tokenFor($momen))->postJson('/api/v1/trips', hikesPayload($overrides));
}

function editTrip($test, User $momen, string $id, array $data)
{
    return $test->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", $data);
}

function acceptOneOnHikes($test, Trip $trip): void
{
    [, $camper] = askToJoin($test, $trip);
    acceptAsOrganiser($test, TripRequest::query()->where('trip_id', $trip->id)->where('leader_id', $camper->id)->firstOrFail());
}

it('creates a camping trip with two hikes and activities', function () {
    $momen = certified();
    $id = createWithHikes($this, $momen)->assertCreated()->json('id');

    $trip = Trip::query()->findOrFail($id);
    $hikes = $trip->hikes()->get();
    expect($hikes)->toHaveCount(2)
        ->and($hikes[0]->starts_at->toIso8601String())->toBe('2026-10-16T16:30:00+00:00')
        ->and($hikes[1]->ends_at->toIso8601String())->toBe('2026-10-17T13:00:00+00:00')
        ->and($hikes[1]->difficulty)->toBe('moderate')
        ->and($hikes[1]->distance_m)->toBe(11000)
        ->and($trip->activities)->toBe(['swimming', 'stargazing']);
    expect(SeriesHike::query()->where('series_id', $trip->series_id)->count())->toBe(2);
});

it('refuses two hikes on one day', function () {
    createWithHikes($this, certified(), ['hikes' => [
        ['day' => 2, 'startsTime' => '09:00', 'endsTime' => '11:00', 'difficulty' => 'easy'],
        ['day' => 2, 'startsTime' => '15:00', 'endsTime' => '17:00', 'difficulty' => 'easy'],
    ]])->assertStatus(422)->assertJsonPath('code', 'validation');
});

it('refuses a hike outside the trip', function (array $hike) {
    createWithHikes($this, certified(), ['hikes' => [$hike]])
        ->assertStatus(422)->assertJsonPath('code', 'hike_outside_trip')->assertJsonPath('details.day', $hike['day']);
})->with([
    'a fourth day' => [['day' => 4, 'startsTime' => '09:00', 'endsTime' => '11:00', 'difficulty' => 'easy']],
    'before the start' => [['day' => 1, 'startsTime' => '15:00', 'endsTime' => '16:30', 'difficulty' => 'easy']],
    'after the end' => [['day' => 3, 'startsTime' => '13:00', 'endsTime' => '15:00', 'difficulty' => 'easy']],
]);

it('refuses a new hike without a difficulty', function () {
    createWithHikes($this, certified(), ['hikes' => [['day' => 2, 'startsTime' => '09:00', 'endsTime' => '11:00', 'difficulty' => null]]])
        ->assertStatus(422)->assertJsonValidationErrors('hikes.0.difficulty');
});

it('refuses hiking as an activity', function () {
    createWithHikes($this, certified(), ['activities' => ['hiking']])->assertStatus(422);
});

it('gives a hike trip one hike at its own times', function () {
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload([
        'kind' => 'hike_pro', 'destination' => ['kind' => 'trail', 'id' => 'water-temple'], 'priceTnd' => 35,
        'startsAt' => '2026-10-17T07:00:00.000Z', 'endsAt' => '2026-10-17T13:00:00.000Z', 'meetupAt' => '2026-10-17T06:30:00.000Z',
        'hikes' => [['day' => 1, 'startsTime' => '01:00', 'endsTime' => '02:00', 'difficulty' => 'hard']],
    ]))->assertCreated()->json('id');

    $hike = TripHike::query()->where('trip_id', $id)->sole();
    expect($hike->starts_at->toIso8601String())->toBe('2026-10-17T07:00:00+00:00')
        ->and($hike->ends_at->toIso8601String())->toBe('2026-10-17T13:00:00+00:00')
        ->and($hike->difficulty)->toBe('hard');
});

it('refuses removing a hike after an accept', function () {
    $momen = certified();
    $trip = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));
    acceptOneOnHikes($this, $trip);

    editTrip($this, $momen, $trip->id, ['hikes' => [hikesPayload()['hikes'][1]]])
        ->assertStatus(409)->assertJsonPath('code', 'hikes_locked');
});

it('refuses changing a set difficulty after an accept', function () {
    $momen = certified();
    $trip = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));
    acceptOneOnHikes($this, $trip);
    $hikes = hikesPayload()['hikes'];
    $hikes[1]['difficulty'] = 'hard';

    editTrip($this, $momen, $trip->id, ['hikes' => $hikes])->assertStatus(409)->assertJsonPath('code', 'hikes_locked');
});

it('allows a first difficulty after an accept', function () {
    $momen = certified();
    $trip = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));
    TripHike::query()->where('trip_id', $trip->id)->where('day', 1)->update(['difficulty' => null]);
    acceptOneOnHikes($this, $trip);

    editTrip($this, $momen, $trip->id, ['hikes' => hikesPayload()['hikes']])->assertOk();
    expect(TripHike::query()->where('trip_id', $trip->id)->where('day', 1)->value('difficulty'))->toBe('easy');
});

it('allows adding a hike and moving times after an accept, with a line in the chat', function () {
    $momen = certified();
    $trip = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));
    acceptOneOnHikes($this, $trip);
    $hikes = hikesPayload()['hikes'];
    $hikes[1]['startsTime'] = '10:00';
    $hikes[] = ['day' => 3, 'startsTime' => '08:00', 'endsTime' => '10:00', 'difficulty' => 'easy'];

    editTrip($this, $momen, $trip->id, ['hikes' => $hikes])->assertOk();

    expect(TripHike::query()->where('trip_id', $trip->id)->count())->toBe(3);
    $moved = TripHike::query()->where('trip_id', $trip->id)->where('day', 2)->sole();
    expect($moved->times_edited)->toBeTrue();
    $line = Message::query()->where('system_key', 'hike_moved')->sole();
    expect($line->system_params)->toBe(['day' => 2, 'startsAt' => '2026-10-17T09:00:00+00:00']);
});

it('refuses a date move that strands a hike', function () {
    $momen = certified();
    $trip = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));

    editTrip($this, $momen, $trip->id, ['endsAt' => '2026-10-17T12:00:00.000Z'])
        ->assertStatus(422)->assertJsonPath('code', 'hike_outside_trip')->assertJsonPath('details.day', 2);
});

it('copies the series hikes that fit to a new date', function () {
    $momen = certified();
    $first = Trip::query()->findOrFail(createWithHikes($this, $momen, ['hikes' => [
        ...hikesPayload()['hikes'],
        ['day' => 3, 'startsTime' => '08:00', 'endsTime' => '10:00', 'difficulty' => 'hard'],
    ]])->json('id'));

    // Sat 24 to Sun 25: two days, so the day 3 hike isn't on it.
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload([
        'seriesId' => $first->series_id, 'meetupAt' => '2026-10-24T06:30:00.000Z',
        'startsAt' => '2026-10-24T07:00:00.000Z', 'endsAt' => '2026-10-25T15:00:00.000Z',
    ]))->assertCreated()->json('id');

    $hikes = TripHike::query()->where('trip_id', $id)->orderBy('day')->get();
    expect($hikes->pluck('day')->all())->toBe([1, 2])
        ->and($hikes[1]->starts_at->toIso8601String())->toBe('2026-10-25T08:00:00+00:00')
        ->and(Trip::query()->findOrFail($id)->activities)->toBe(['swimming', 'stargazing']);
});

it('keeps hand-edited times when the series changes', function () {
    $momen = certified();
    $a = Trip::query()->findOrFail(createWithHikes($this, $momen)->json('id'));
    // Fri 30 Oct to Sun 1 Nov, the same shape a fortnight later.
    $b = Trip::query()->findOrFail($this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload([
        'seriesId' => $a->series_id, 'meetupAt' => '2026-10-30T15:30:00.000Z',
        'startsAt' => '2026-10-30T16:00:00.000Z', 'endsAt' => '2026-11-01T13:00:00.000Z',
    ]))->assertCreated()->json('id'));
    $hikes = hikesPayload()['hikes'];
    $hikes[1]['startsTime'] = '10:00';
    editTrip($this, $momen, $b->id, ['hikes' => $hikes])->assertOk(); // b's day 2 moved by hand

    $seriesHikes = SeriesHike::query()->where('series_id', $a->series_id)->orderBy('day')->get();
    $this->withToken(tokenFor($momen))->postJson("/api/v1/series/{$a->series_id}", ['hikes' => [
        ['seriesHikeId' => $seriesHikes[0]->id, 'day' => 1, 'startsTime' => '17:30', 'endsTime' => '19:00', 'difficulty' => 'easy'],
        ['seriesHikeId' => $seriesHikes[1]->id, 'day' => 2, 'startsTime' => '08:00', 'endsTime' => '13:00', 'difficulty' => 'moderate'],
    ]])->assertOk();

    $local = fn (Trip $t) => TripHike::query()->where('trip_id', $t->id)->where('day', 2)->sole()->starts_at->setTimezone('Africa/Tunis')->format('H:i');
    expect($local($a))->toBe('08:00')
        ->and($local($b))->toBe('10:00');
});
