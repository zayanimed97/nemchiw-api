<?php

use Modules\Identity\Models\User;
use Modules\Spots\Models\Spot;
use Modules\Trips\Actions\RequestTransitions;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripVehicle;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
});

function louagePayload(array $overrides = []): array
{
    return campingPayload(array_merge([
        'transport' => 'both',
        'vehicles' => [['type' => 'louage', 'seats' => 8]],
        'driversMeetupUrl' => 'https://maps.app.goo.gl/car',
        'driversMeetupAt' => '2026-10-16T18:30:00.000Z',
    ], $overrides));
}

it('defaults to meeting on site', function () {
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload())
        ->assertCreated()
        ->assertJsonPath('transport', 'on_site')
        ->assertJsonPath('vehicles', [])
        ->assertJsonPath('vehicleSeatsHeld', 0)
        ->assertJsonPath('driversMeetup', null)
        ->json('id');
    expect(Trip::query()->findOrFail($id)->transport)->toBe('on_site');
});

it('saves a louage with drivers meeting elsewhere', function () {
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', louagePayload())
        ->assertCreated()
        ->assertJsonPath('transport', 'both')
        ->assertJsonPath('vehicles', [['type' => 'louage', 'seats' => 8]])
        ->assertJsonPath('driversMeetup.url', 'https://maps.app.goo.gl/car')
        ->assertJsonPath('driversMeetup.at', '2026-10-16T18:30:00.000Z')
        ->json('id');

    $this->app['auth']->forgetGuards();
    $this->withoutToken()->getJson("/api/v1/trips/{$id}")
        ->assertJsonPath('transport', 'both')
        ->assertJsonPath('vehicles.0.type', 'louage')
        ->assertJsonPath('driversMeetup', null);
    $this->getJson('/api/v1/trips')->assertJsonPath('data.0.vehicles.0.seats', 8);
});

it('refuses a vehicle without seats, two vehicles, or a vehicle on site', function (array $overrides, string $field) {
    $this->withToken(tokenFor(certified()))->postJson('/api/v1/trips', louagePayload($overrides))
        ->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'together without a vehicle' => [['transport' => 'together', 'vehicles' => [], 'driversMeetupUrl' => null, 'driversMeetupAt' => null], 'vehicles'],
    'two vehicles' => [['vehicles' => [['type' => 'louage', 'seats' => 8], ['type' => 'car', 'seats' => 4]]], 'vehicles'],
    'a vehicle on site' => [['transport' => 'on_site', 'driversMeetupUrl' => null, 'driversMeetupAt' => null], 'vehicles'],
    'no seats' => [['vehicles' => [['type' => 'louage', 'seats' => 0]]], 'vehicles.0.seats'],
    'too many seats' => [['vehicles' => [['type' => 'louage', 'seats' => 61]]], 'vehicles.0.seats'],
    'a boat' => [['vehicles' => [['type' => 'boat', 'seats' => 8]]], 'vehicles.0.type'],
]);

it('needs the drivers meeting point with both', function (array $overrides, string $field) {
    $this->withToken(tokenFor(certified()))->postJson('/api/v1/trips', louagePayload($overrides))
        ->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'no url' => [['driversMeetupUrl' => null], 'driversMeetupUrl'],
    'no time' => [['driversMeetupAt' => null], 'driversMeetupAt'],
    'after the end' => [['driversMeetupAt' => '2026-10-18T14:00:00.000Z'], 'driversMeetupAt'],
    'with together' => [['transport' => 'together'], 'driversMeetupUrl'],
]);

it('keeps held seats when the organiser edits transport', function () {
    $momen = certified();
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $momen->id]);
    TripRequestFactory::new()->accepted()->forTrip($trip)->withMembers(3)->seats(3)->create();
    TripRequestFactory::new()->accepted()->forTrip($trip)->seats(0)->create();
    $edit = fn (array $body) => $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$trip->id}", $body);

    $edit(['vehicles' => [['type' => 'louage', 'seats' => 2]]])->assertStatus(409)->assertJsonPath('code', 'transport_locked');
    $edit(['transport' => 'on_site', 'vehicles' => [], 'driversMeetupUrl' => null, 'driversMeetupAt' => null])
        ->assertStatus(409)->assertJsonPath('code', 'transport_locked');
    $edit(['transport' => 'together', 'driversMeetupUrl' => null, 'driversMeetupAt' => null])
        ->assertStatus(409)->assertJsonPath('code', 'transport_locked');
    $edit(['vehicles' => [['type' => 'minibus', 'seats' => 3]]])->assertOk()
        ->assertJsonPath('vehicles', [['type' => 'minibus', 'seats' => 3]])
        ->assertJsonPath('vehicleSeatsHeld', 3);
});

it('allows any change before the first accept', function () {
    $momen = certified();
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $momen->id]);
    TripRequestFactory::new()->forTrip($trip)->seats(1)->create();

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$trip->id}", ['transport' => 'on_site', 'vehicles' => [], 'driversMeetupUrl' => null, 'driversMeetupAt' => null])
        ->assertOk()->assertJsonPath('transport', 'on_site')->assertJsonPath('vehicles', [])->assertJsonPath('driversMeetup', null);
});

function askFor($test, $user, Trip $trip, array $body = [])
{
    app('auth')->forgetGuards();

    return $test->withToken(tokenFor($user))->postJson("/api/v1/trips/{$trip->id}/requests", $body);
}

function acceptAs($test, Trip $trip, TripRequest $request)
{
    app('auth')->forgetGuards();

    return $test->withToken(tokenFor(User::find($trip->organiser_id)))->postJson("/api/v1/requests/{$request->id}/accept");
}

it('takes the vehicle seats a solo camper asks for', function () {
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create();
    askFor($this, tripReady(), $trip, ['vehicleSeats' => 1])->assertCreated()->assertJsonPath('myRequest.vehicleSeats', 1);
    askFor($this, tripReady(), $trip, ['vehicleSeats' => 2])->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');
    askFor($this, tripReady(), TripFactory::new()->create(), ['vehicleSeats' => 1])->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');
});

it('seats everyone on a together trip', function () {
    $trip = TripFactory::new()->withVehicle('minibus', 8, 'together')->create();
    askFor($this, tripReady(), $trip)->assertCreated()->assertJsonPath('myRequest.vehicleSeats', 1);
    askFor($this, tripReady(), $trip, ['vehicleSeats' => 0])->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');
});

it('holds seats at accept and refuses what no longer fits', function () {
    $trip = TripFactory::new()->withVehicle('louage', 4, 'both')->create();
    $a = TripRequestFactory::new()->forTrip($trip)->withMembers(3)->seats(3)->create();
    $b = TripRequestFactory::new()->forTrip($trip)->seats(1)->create();
    $c = TripRequestFactory::new()->forTrip($trip)->withMembers(2)->seats(2)->create();

    acceptAs($this, $trip, $a)->assertOk()->assertJsonPath('vehicleSeatsHeld', 3);
    acceptAs($this, $trip, $b)->assertOk()->assertJsonPath('vehicleSeatsHeld', 4);
    acceptAs($this, $trip, $c)->assertStatus(409)->assertJsonPath('code', 'vehicle_full')->assertJsonPath('details.left', 0);
    expect($c->fresh()->status)->toBe('pending');

    app(RequestTransitions::class)->withdraw($b->fresh(), $b->leader_id);
    expect($trip->fresh()->vehicleSeatsHeld())->toBe(3);
});

it('refuses an ask the vehicle cannot take right now', function () {
    $trip = TripFactory::new()->withVehicle('louage', 2, 'both')->create();
    TripRequestFactory::new()->accepted()->forTrip($trip)->withMembers(2)->seats(2)->create();

    askFor($this, tripReady(), $trip, ['vehicleSeats' => 1])->assertStatus(409)->assertJsonPath('code', 'vehicle_full')->assertJsonPath('details.left', 0);
    askFor($this, tripReady(), $trip, ['vehicleSeats' => 0])->assertCreated()->assertJsonPath('myRequest.vehicleSeats', 0);
});

it('refuses a together party bigger than the seats left', function () {
    [$leader, $party, , $trip] = readyPartyOf($this, 4);
    TripVehicle::query()->create(['trip_id' => $trip->id, 'position' => 0, 'type' => 'louage', 'seats' => 8]);
    $trip->forceFill(['transport' => 'together'])->save();
    TripRequestFactory::new()->accepted()->forTrip($trip)->withMembers(5)->seats(5)->create();

    askAsParty($this, $leader, $party, $trip)->assertStatus(409)->assertJsonPath('code', 'vehicle_full')->assertJsonPath('details.left', 3);
});

it('lets a party leader say how many ride', function () {
    [$leader, $party, , $trip] = readyPartyOf($this, 4);
    TripVehicle::query()->create(['trip_id' => $trip->id, 'position' => 0, 'type' => 'louage', 'seats' => 8]);
    $trip->forceFill(['transport' => 'both', 'drivers_meetup_url' => 'https://maps.app.goo.gl/car', 'drivers_meetup_at' => $trip->starts_at])->save();

    partyAs($this, $leader)->postJson("/api/v1/trips/{$trip->id}/requests", ['partyId' => $party->id, 'vehicleSeats' => 6])
        ->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');
    partyAs($this, $leader)->postJson("/api/v1/trips/{$trip->id}/requests", ['partyId' => $party->id, 'vehicleSeats' => 3])
        ->assertCreated()->assertJsonPath('myRequest.vehicleSeats', 3);
});

it("gives back a leaving member's seat", function () {
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create();
    $all = TripRequestFactory::new()->accepted()->forTrip($trip)->withMembers(3)->seats(3)->create();
    $one = TripRequestFactory::new()->accepted()->forTrip($trip)->withMembers(3)->seats(1)->create();
    $leave = fn (TripRequest $r) => app(RequestTransitions::class)->removeMember($r->id, $r->members()->where('user_id', '!=', $r->leader_id)->value('user_id'), 'x');

    $leave($all);
    $leave($one);

    expect($all->fresh()->vehicle_seats)->toBe(2)->and($one->fresh()->vehicle_seats)->toBe(1);
});

it('shows each hosted request how many need a seat', function () {
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create();
    TripRequestFactory::new()->forTrip($trip)->withMembers(2)->seats(1)->create();
    $this->app['auth']->forgetGuards();

    $this->withToken(tokenFor(User::find($trip->organiser_id)))->getJson('/api/v1/me/trips')
        ->assertJsonPath('hosting.0.requests.0.vehicleSeats', 1);
});

it('recounts a pending request when the organiser changed how they travel', function () {
    $trip = TripFactory::new()->create(); // on site
    $request = TripRequestFactory::new()->forTrip($trip)->withMembers(3)->create();
    TripVehicle::query()->create(['trip_id' => $trip->id, 'position' => 0, 'type' => 'louage', 'seats' => 2]);
    $trip->forceFill(['transport' => 'together'])->save();

    acceptAs($this, $trip, $request)->assertStatus(409)->assertJsonPath('code', 'vehicle_full')->assertJsonPath('details.left', 2);

    TripVehicle::query()->where('trip_id', $trip->id)->update(['seats' => 8]);
    acceptAs($this, $trip, $request)->assertOk()->assertJsonPath('vehicleSeatsHeld', 3);
});

it('accepts a request that asked for a seat once the trip went back to on site', function () {
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create();
    $request = TripRequestFactory::new()->forTrip($trip)->seats(1)->create();
    TripVehicle::query()->where('trip_id', $trip->id)->delete();
    $trip->forceFill(['transport' => 'on_site', 'drivers_meetup_url' => null, 'drivers_meetup_at' => null])->save();

    acceptAs($this, $trip, $request)->assertOk();
    expect($request->fresh()->vehicle_seats)->toBe(0);
});

it('keeps the drivers meeting point before the end when only the end moves', function () {
    $momen = certified();
    $trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $momen->id]);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$trip->id}", ['endsAt' => $trip->starts_at->addHour()->toIso8601String()])
        ->assertStatus(422)->assertJsonValidationErrors('driversMeetupAt');
});
