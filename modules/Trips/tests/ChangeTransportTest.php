<?php

use Illuminate\Support\Facades\Http;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Push\Models\PushToken;
use Modules\Spots\Models\Spot;
use Modules\Trips\Actions\Tick;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    $this->momen = certified(['first_name' => 'Momen']);
    $this->trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $this->momen->id]);
});

/** A request with a conversation and push tokens for both sides. */
function rideRequest(Trip $trip, string $state = 'accepted', int $seats = 0, int $people = 1): TripRequest
{
    $factory = TripRequestFactory::new()->forTrip($trip)->seats($seats)->withMembers($people);
    $request = ($state === 'accepted' ? $factory->accepted() : $factory)->create();
    Conversation::query()->create([
        'request_id' => $request->id, 'trip_id' => $trip->id, 'camper_id' => $request->leader_id, 'organiser_id' => $trip->organiser_id,
        'trip_title' => $trip->title, 'trip_kind' => $trip->kind, 'trip_starts_at' => $trip->starts_at,
    ]);
    foreach ([$request->leader_id, $trip->organiser_id] as $id) {
        PushToken::query()->firstOrCreate(['token' => "ExponentPushToken[{$id}]"], ['user_id' => $id, 'platform' => 'android', 'locale' => 'en', 'last_seen_at' => now()]);
    }

    return $request;
}

function lineKeys(TripRequest $request): array
{
    $c = Conversation::query()->where('request_id', $request->id)->sole();

    return Message::query()->where('conversation_id', $c->id)->where('kind', 'system')->orderBy('id')->pluck('system_key')->all();
}

function pushTitlesTo(string $userId): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$userId}]")->pluck('title')->values()->all();
}

function changeAs($test, string $userId, TripRequest $request, string $path = '', array $body = [])
{
    return $test->withToken(tokenFor(\Modules\Identity\Models\User::query()->findOrFail($userId)))
        ->postJson("/api/v1/requests/{$request->id}/transport{$path}", $body);
}

it('lowers vehicle seats at once', function () {
    $amira = rideRequest($this->trip, 'accepted', 1);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 0])->assertOk()
        ->assertJsonPath('myRequest.vehicleSeats', 0)
        ->assertJsonPath('myRequest.pendingVehicleSeats', null)
        ->assertJsonPath('vehicleSeatsHeld', 0);
    expect(lineKeys($amira))->toBe(['transport_changed'])
        ->and(pushTitlesTo($this->momen->id))->toHaveCount(1);
    $line = Message::query()->where('system_key', 'transport_changed')->sole();
    expect($line->system_params['seats'])->toBe(0);
});

it('asks the organiser for more seats', function () {
    $amira = rideRequest($this->trip);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk()
        ->assertJsonPath('myRequest.vehicleSeats', 0)
        ->assertJsonPath('myRequest.pendingVehicleSeats', 1)
        ->assertJsonPath('vehicleSeatsHeld', 0);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertStatus(409)->assertJsonPath('code', 'change_pending');

    $hosted = $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/trips')->json('hosting.0.requests.0');
    expect($hosted['pendingVehicleSeats'])->toBe(1);

    changeAs($this, $this->momen->id, $amira, '/accept')->assertOk()->assertJsonPath('vehicleSeatsHeld', 1);
    expect($amira->refresh()->vehicle_seats)->toBe(1)->and($amira->pending_vehicle_seats)->toBeNull()
        ->and(lineKeys($amira))->toBe(['transport_asked', 'transport_accepted'])
        ->and(pushTitlesTo($amira->leader_id))->toHaveCount(1);
});

it('lets the camper cancel and the organiser decline', function () {
    $amira = rideRequest($this->trip);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk();
    changeAs($this, $amira->leader_id, $amira, '/cancel')->assertOk()->assertJsonPath('myRequest.pendingVehicleSeats', null);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk();
    changeAs($this, $this->momen->id, $amira, '/decline')->assertOk();
    expect($amira->refresh()->pending_vehicle_seats)->toBeNull()->and($amira->vehicle_seats)->toBe(0)
        ->and(lineKeys($amira))->toBe(['transport_asked', 'transport_asked', 'transport_declined']);
});

it('edits a pending request directly', function () {
    $amira = rideRequest($this->trip, 'pending');
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk()
        ->assertJsonPath('myRequest.vehicleSeats', 1)->assertJsonPath('myRequest.pendingVehicleSeats', null);

    TripRequestFactory::new()->accepted()->forTrip($this->trip)->withMembers(8)->seats(8)->create();
    $anas = rideRequest($this->trip, 'pending');
    changeAs($this, $anas->leader_id, $anas, '', ['vehicleSeats' => 1])->assertStatus(409)
        ->assertJsonPath('code', 'vehicle_full')->assertJsonPath('details.left', 0);
});

it('keeps the change when the vehicle filled meanwhile', function () {
    $amira = rideRequest($this->trip);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk();
    TripRequestFactory::new()->accepted()->forTrip($this->trip)->withMembers(8)->seats(8)->create();
    changeAs($this, $this->momen->id, $amira, '/accept')->assertStatus(409)->assertJsonPath('code', 'vehicle_full');
    expect($amira->refresh()->pending_vehicle_seats)->toBe(1);
});

it('refuses changes on together and on site trips, too many people, and after the start', function () {
    $onSite = TripFactory::new()->create(['organiser_id' => $this->momen->id]);
    $a = rideRequest($onSite);
    changeAs($this, $a->leader_id, $a, '', ['vehicleSeats' => 1])->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');

    $b = rideRequest($this->trip);
    changeAs($this, $b->leader_id, $b, '', ['vehicleSeats' => 2])->assertStatus(422)->assertJsonValidationErrors('vehicleSeats');

    $this->travelTo($this->trip->starts_at->addMinute());
    changeAs($this, $b->leader_id, $b, '', ['vehicleSeats' => 1])->assertStatus(409)->assertJsonPath('code', 'trip_not_open');
});

it('lapses pending changes when the trip starts', function () {
    $amira = rideRequest($this->trip, 'accepted', 0);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk();
    $amira->forceFill(['status' => 'joined', 'joined_at' => now()])->save();
    $this->travelTo($this->trip->starts_at->addMinute());
    app(Tick::class)();
    expect($amira->refresh()->pending_vehicle_seats)->toBeNull();
});

it('lets only the leader change and only the organiser decide', function () {
    $amira = rideRequest($this->trip);
    changeAs($this, $this->momen->id, $amira, '', ['vehicleSeats' => 1])->assertStatus(403);
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk();
    changeAs($this, $amira->leader_id, $amira, '/accept')->assertStatus(403);
});

it('lowers a pending request even when the vehicle filled meanwhile', function () {
    $amira = rideRequest($this->trip, 'pending', 3, 3);
    TripRequestFactory::new()->accepted()->forTrip($this->trip)->withMembers(8)->seats(8)->create();
    changeAs($this, $amira->leader_id, $amira, '', ['vehicleSeats' => 1])->assertOk()->assertJsonPath('myRequest.vehicleSeats', 1);
});
