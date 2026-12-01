<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    $this->momen = certified(['first_name' => 'Momen']);
    $this->trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $this->momen->id]);
    $this->anas = TripRequestFactory::new()->accepted()->forTrip($this->trip)->seats(0)->create();
    $this->khalil = TripRequestFactory::new()->accepted()->forTrip($this->trip)->seats(0)->create();
    $this->amira = TripRequestFactory::new()->accepted()->forTrip($this->trip)->withMembers(5)->seats(3)->create();
});

function carpoolAs($test, string $userId)
{
    return $test->withToken(tokenFor(User::query()->findOrFail($userId)));
}

function offerCar($test, TripRequest $request, int $seats = 3, array $extra = [])
{
    return carpoolAs($test, $request->leader_id)->postJson("/api/v1/trips/{$request->trip_id}/cars", array_merge([
        'seats' => $seats, 'leavingFrom' => 'Ariana, near the Carrefour', 'leavesAt' => '2026-10-16T06:00:00.000Z',
    ], $extra));
}

function askSeats($test, TripRequest $asker, string $carId, int $seats = 1)
{
    return carpoolAs($test, $asker->leader_id)->postJson("/api/v1/cars/{$carId}/rides", ['seats' => $seats]);
}

function rideAction($test, string $userId, string $rideId, string $action)
{
    return carpoolAs($test, $userId)->postJson("/api/v1/rides/{$rideId}/{$action}");
}

it('offers seats in a car', function () {
    offerCar($this, $this->anas)->assertOk()
        ->assertJsonPath('cars.0.seats', 3)
        ->assertJsonPath('cars.0.seatsLeft', 3)
        ->assertJsonPath('cars.0.leavingFrom', 'Ariana, near the Carrefour')
        ->assertJsonPath('cars.0.mine', true);
    offerCar($this, $this->anas)->assertStatus(409)->assertJsonPath('code', 'already_in_car');
    offerCar($this, $this->khalil, 0)->assertStatus(422);
    offerCar($this, $this->khalil, 9)->assertStatus(422);
    carpoolAs($this, $this->momen->id)->postJson("/api/v1/trips/{$this->trip->id}/cars", ['seats' => 2])
        ->assertStatus(403)->assertJsonPath('code', 'not_on_trip');
    $pending = TripRequestFactory::new()->forTrip($this->trip)->create();
    offerCar($this, $pending)->assertStatus(403)->assertJsonPath('code', 'not_on_trip');

    $together = TripFactory::new()->withVehicle('minibus', 8, 'together')->create(['organiser_id' => $this->momen->id]);
    $rider = TripRequestFactory::new()->accepted()->forTrip($together)->seats(1)->create();
    offerCar($this, $rider)->assertStatus(422);
});

it('refuses a car from a request riding the vehicle in full', function () {
    $solo = TripRequestFactory::new()->accepted()->forTrip($this->trip)->seats(1)->create();
    offerCar($this, $solo)->assertStatus(422)->assertJsonPath('code', 'not_driving');
});

it('asks, accepts and fills a car', function () {
    $carId = offerCar($this, $this->anas)->json('cars.0.id');
    $rideId = askSeats($this, $this->khalil, $carId)->assertOk()->json('cars.0.rides.0.id');
    expect(TripRide::query()->findOrFail($rideId)->status)->toBe('pending');
    askSeats($this, $this->khalil, $carId)->assertStatus(409)->assertJsonPath('code', 'already_in_car');

    rideAction($this, $this->anas->leader_id, $rideId, 'accept')->assertOk()
        ->assertJsonPath('cars.0.seatsLeft', 2)
        ->assertJsonPath('cars.0.rides.0.status', 'accepted');

    $amiraRide = askSeats($this, $this->amira, $carId, 3)->assertStatus(409)->assertJsonPath('code', 'car_full');
    $amiraRide->assertJsonPath('details.left', 2);
});

it('checks the seats left again at accept', function () {
    $carId = offerCar($this, $this->anas, 2)->json('cars.0.id');
    $first = askSeats($this, $this->amira, $carId, 2)->json('cars.0.rides.0.id');
    $second = askSeats($this, $this->khalil, $carId, 1)->json('cars.0.rides.0.id');
    rideAction($this, $this->anas->leader_id, $first, 'accept')->assertOk();
    rideAction($this, $this->anas->leader_id, $second, 'accept')->assertStatus(409)
        ->assertJsonPath('code', 'car_full')->assertJsonPath('details.left', 0);
});

it('takes car seats from own-way people first, then gives vehicle seats back', function () {
    $carId = offerCar($this, $this->anas, 4)->json('cars.0.id');
    $ride = askSeats($this, $this->amira, $carId, 2)->json('cars.0.rides.0.id');
    rideAction($this, $this->anas->leader_id, $ride, 'accept')->assertOk();
    expect($this->amira->refresh()->vehicle_seats)->toBe(3);

    rideAction($this, $this->amira->leader_id, $ride, 'leave')->assertOk();
    $ride = askSeats($this, $this->amira, $carId, 4)->json('cars.0.rides.0.id');
    rideAction($this, $this->anas->leader_id, $ride, 'accept')->assertOk()->assertJsonPath('vehicleSeatsHeld', 1);
    expect($this->amira->refresh()->vehicle_seats)->toBe(1);
});

it('splits a party across cars', function () {
    $anasCar = offerCar($this, $this->anas, 2)->json('cars.0.id');
    $khalilCar = collect(offerCar($this, $this->khalil, 2)->json('cars'))->firstWhere('mine', true)['id'];
    rideAction($this, $this->anas->leader_id, askSeats($this, $this->amira, $anasCar, 2)->json('cars.0.rides.0.id'), 'accept')->assertOk();
    $ride = askSeats($this, $this->amira, $khalilCar, 2)->assertOk();
    rideAction($this, $this->khalil->leader_id, TripRide::query()->where('car_id', $khalilCar)->sole()->id, 'accept')->assertOk();

    expect($this->amira->refresh()->rideSeats())->toBe(4)->and($this->amira->vehicle_seats)->toBe(1);
    carpoolAs($this, $this->amira->leader_id)->getJson("/api/v1/trips/{$this->trip->id}")->assertJsonPath('myRequest.rideSeats', 4);
    askSeats($this, $this->amira, $anasCar, 1)->assertStatus(409)->assertJsonPath('code', 'already_in_car');
});

it('declines, withdraws, leaves and removes riders', function () {
    $carId = offerCar($this, $this->anas)->json('cars.0.id');
    $ride = askSeats($this, $this->khalil, $carId)->json('cars.0.rides.0.id');
    rideAction($this, $this->anas->leader_id, $ride, 'decline')->assertOk();
    expect(TripRide::query()->findOrFail($ride)->status)->toBe('declined');

    $ride = askSeats($this, $this->khalil, $carId)->json('cars.0.rides.0.id');
    rideAction($this, $this->khalil->leader_id, $ride, 'withdraw')->assertOk();
    expect(TripRide::query()->findOrFail($ride)->status)->toBe('withdrawn');

    $ride = askSeats($this, $this->khalil, $carId)->json('cars.0.rides.0.id');
    rideAction($this, $this->khalil->leader_id, $ride, 'accept')->assertStatus(403);
    rideAction($this, $this->anas->leader_id, $ride, 'accept')->assertOk();
    rideAction($this, $this->anas->leader_id, $ride, 'remove')->assertOk()->assertJsonPath('cars.0.seatsLeft', 3);
    expect(TripRide::query()->findOrFail($ride)->status)->toBe('removed');
});

it('keeps seats when a driver edits, and removes the car', function () {
    $carId = offerCar($this, $this->anas, 3)->json('cars.0.id');
    rideAction($this, $this->anas->leader_id, askSeats($this, $this->amira, $carId, 2)->json('cars.0.rides.0.id'), 'accept');
    carpoolAs($this, $this->anas->leader_id)->postJson("/api/v1/cars/{$carId}", ['seats' => 1])->assertStatus(409)->assertJsonPath('code', 'car_full');
    carpoolAs($this, $this->anas->leader_id)->postJson("/api/v1/cars/{$carId}", ['seats' => 2, 'leavingFrom' => null, 'leavesAt' => null])->assertOk()
        ->assertJsonPath('cars.0.seatsLeft', 0)->assertJsonPath('cars.0.leavingFrom', null);
    carpoolAs($this, $this->khalil->leader_id)->postJson("/api/v1/cars/{$carId}", ['seats' => 5])->assertStatus(403);

    carpoolAs($this, $this->anas->leader_id)->postJson("/api/v1/cars/{$carId}/remove")->assertOk()->assertJsonPath('cars', []);
    expect(TripCar::query()->findOrFail($carId)->removed_at)->not->toBeNull()
        ->and(TripRide::query()->where('car_id', $carId)->sole()->status)->toBe('ended');
});

it('shows cars only to people on the trip', function () {
    $carId = offerCar($this, $this->anas)->json('cars.0.id');
    askSeats($this, $this->khalil, $carId);
    askSeats($this, $this->amira, $carId, 2);

    $stranger = tripReady();
    carpoolAs($this, $stranger->id)->getJson("/api/v1/trips/{$this->trip->id}")->assertJsonMissingPath('cars');
    $this->app['auth']->forgetGuards();
    $this->withoutToken()->getJson("/api/v1/trips/{$this->trip->id}")->assertJsonMissingPath('cars');

    carpoolAs($this, $this->khalil->leader_id)->getJson("/api/v1/trips/{$this->trip->id}")
        ->assertJsonCount(1, 'cars.0.rides')->assertJsonPath('cars.0.rides.0.requestId', $this->khalil->id)
        ->assertJsonPath('cars.0.mine', false)->assertJsonPath('cars.0.driver.firstName', 'Sami');
    carpoolAs($this, $this->anas->leader_id)->getJson("/api/v1/trips/{$this->trip->id}")->assertJsonCount(2, 'cars.0.rides');
    carpoolAs($this, $this->momen->id)->getJson("/api/v1/trips/{$this->trip->id}")->assertJsonCount(1, 'cars');
});

it('says how each request travels to the organiser', function () {
    $carId = offerCar($this, $this->anas, 3)->json('cars.0.id');
    rideAction($this, $this->anas->leader_id, askSeats($this, $this->amira, $carId, 2)->json('cars.0.rides.0.id'), 'accept');

    $requests = collect(carpoolAs($this, $this->momen->id)->getJson('/api/v1/me/trips')->json('hosting.0.requests'))->keyBy('id');
    expect($requests[$this->amira->id]['rides'])->toBe([['carId' => $carId, 'driverName' => 'Sami', 'seats' => 2]])
        ->and($requests[$this->amira->id]['drives'])->toBeNull()
        ->and($requests[$this->anas->id]['drives'])->toBe(['seats' => 3, 'seatsLeft' => 1])
        ->and($requests[$this->khalil->id]['rides'])->toBe([]);
});
