<?php

use Modules\Spots\Models\Spot;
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
