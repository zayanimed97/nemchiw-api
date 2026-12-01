<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\TripFinished;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    $momen = certified(['first_name' => 'Momen']);
    $this->trip = TripFactory::new()->withVehicle('louage', 8, 'both')->create(['organiser_id' => $momen->id, 'title' => 'Ain Draham weekend']);
    $this->anas = TripRequestFactory::new()->accepted()->forTrip($this->trip)->create(['leader_id' => tripReady(['first_name' => 'Anas'])->id]);
    $this->khalil = TripRequestFactory::new()->accepted()->forTrip($this->trip)->create(['leader_id' => tripReady(['first_name' => 'Khalil'])->id]);
    $this->amira = TripRequestFactory::new()->accepted()->forTrip($this->trip)->withMembers(3)->create(['leader_id' => tripReady(['first_name' => 'Amira'])->id]);
    foreach ([$this->anas, $this->khalil, $this->amira] as $r) {
        foreach ($r->members()->pluck('user_id') as $id) {
            PushToken::query()->create(['user_id' => $id, 'token' => "ExponentPushToken[{$id}]", 'platform' => 'android', 'locale' => 'en', 'last_seen_at' => now()]);
        }
    }
    $this->carId = $this->withToken(tokenFor(User::query()->findOrFail($this->anas->leader_id)))
        ->postJson("/api/v1/trips/{$this->trip->id}/cars", ['seats' => 4])->assertOk()->json('cars.0.id');
});

function as_(string $userId)
{
    return test()->withToken(tokenFor(User::query()->findOrFail($userId)));
}

function rideFor(TripRequest $request, string $carId, int $seats = 1): string
{
    return as_($request->leader_id)->postJson("/api/v1/cars/{$carId}/rides", ['seats' => $seats])->assertOk()->json('cars.0.rides.0.id');
}

function sayIn(string $conversationId, string $userId, string $body = 'Salam')
{
    return as_($userId)->postJson("/api/v1/conversations/{$conversationId}/messages", ['clientId' => (string) Str::uuid(), 'kind' => 'text', 'body' => $body]);
}

function carPushes(string $userId): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$userId}]")
        ->map(fn ($p) => [$p['title'], $p['data']['type'] ?? null])->values()->all();
}

it('opens one chat at the first accept, where driver and rider leader write', function () {
    $ride = rideFor($this->khalil, $this->carId);
    expect(Conversation::query()->where('car_id', $this->carId)->exists())->toBeFalse();
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept")->assertOk();

    $c = Conversation::query()->where('car_id', $this->carId)->sole();
    sayIn($c->id, $this->anas->leader_id)->assertCreated()->assertJsonPath('senderName', 'Anas');
    sayIn($c->id, $this->khalil->leader_id)->assertCreated()->assertJsonPath('senderName', 'Khalil');
    sayIn($c->id, tripReady()->id)->assertStatus(403);

    $feed = as_($this->khalil->leader_id)->getJson('/api/v1/me/conversations')->json('data');
    $car = collect($feed)->firstWhere('carId', $this->carId);
    expect($car['trip']['kind'])->toBe('car')
        ->and($car['car']['driver']['firstName'])->toBe('Anas')
        ->and($car['requestStatus'])->toBe('accepted')
        ->and($car['role'])->toBe('camper');
    expect(Message::query()->where('conversation_id', $c->id)->where('kind', 'system')->pluck('system_key')->all())->toBe(['car_joined']);
});

it('lets a rider party read and only its leader write', function () {
    $ride = rideFor($this->amira, $this->carId, 2);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept")->assertOk();
    $c = Conversation::query()->where('car_id', $this->carId)->sole();
    $member = $this->amira->members()->where('user_id', '!=', $this->amira->leader_id)->value('user_id');
    as_($member)->getJson("/api/v1/conversations/{$c->id}/messages")->assertOk();
    $feed = collect(as_($member)->getJson('/api/v1/me/conversations')->json('data'))->firstWhere('carId', $this->carId);
    expect($feed['role'])->toBe('member');
    sayIn($c->id, $member)->assertStatus(403);
    sayIn($c->id, $this->amira->leader_id)->assertCreated();
});

it('removes a rider who leaves and closes the chat when the car goes', function () {
    $ride = rideFor($this->khalil, $this->carId);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept");
    $c = Conversation::query()->where('car_id', $this->carId)->sole();

    as_($this->khalil->leader_id)->postJson("/api/v1/rides/{$ride}/leave")->assertOk();
    as_($this->khalil->leader_id)->getJson("/api/v1/conversations/{$c->id}/messages")->assertStatus(403);

    as_($this->anas->leader_id)->postJson("/api/v1/cars/{$this->carId}/remove")->assertOk();
    sayIn($c->id, $this->anas->leader_id)->assertStatus(409)->assertJsonPath('code', 'conversation_closed');
    expect(Message::query()->where('conversation_id', $c->id)->where('kind', 'system')->pluck('system_key')->all())
        ->toBe(['car_joined', 'car_left', 'car_removed']);
});

it('closes car chats with the trip', function () {
    $ride = rideFor($this->khalil, $this->carId);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept")->assertOk();
    event(new TripFinished($this->trip->id));
    expect(Conversation::query()->where('car_id', $this->carId)->sole()->closes_at)->not->toBeNull();
});

it('tells the right people about rides', function () {
    $ride = rideFor($this->khalil, $this->carId);
    expect(carPushes($this->anas->leader_id))->toBe([['Khalil asks for 1 seat in your car · Ain Draham weekend', 'trip']]);

    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept");
    expect(carPushes($this->khalil->leader_id))->toBe([['Anas has a seat for you · Ain Draham weekend', 'message']]);

    $amiraRide = rideFor($this->amira, $this->carId, 2);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$amiraRide}/decline");
    foreach ($this->amira->members()->pluck('user_id') as $id) {
        expect(carPushes($id))->toBe([['Anas has no seat for you · Ain Draham weekend', 'trip']]);
    }

    as_($this->khalil->leader_id)->postJson("/api/v1/rides/{$ride}/leave");
    expect(collect(carPushes($this->anas->leader_id))->pluck(0)->last())->toBe('Khalil left your car · Ain Draham weekend');

    $ride = rideFor($this->khalil, $this->carId);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept");
    as_($this->anas->leader_id)->postJson("/api/v1/cars/{$this->carId}/remove");
    expect(collect(carPushes($this->khalil->leader_id))->pluck(0)->last())->toBe("Anas's car is cancelled · Ain Draham weekend");
});

it("tells riders when the driver's request ends, but not when the whole trip is cancelled", function () {
    $ride = rideFor($this->khalil, $this->carId);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept")->assertOk();
    as_($this->anas->leader_id)->postJson("/api/v1/requests/{$this->anas->id}/withdraw")->assertOk();
    expect(collect(carPushes($this->khalil->leader_id))->pluck(0)->last())->toBe("Anas's car is cancelled · Ain Draham weekend");
});

it('drops someone who leaves a rider party from the car chat', function () {
    $ride = rideFor($this->amira, $this->carId, 2);
    as_($this->anas->leader_id)->postJson("/api/v1/rides/{$ride}/accept")->assertOk();
    $c = Conversation::query()->where('car_id', $this->carId)->sole();
    $member = $this->amira->members()->where('user_id', '!=', $this->amira->leader_id)->value('user_id');
    app(\Modules\Trips\Actions\RequestTransitions::class)->removeMember($this->amira->id, $member, $member);
    as_($member)->getJson("/api/v1/conversations/{$c->id}/messages")->assertStatus(403);

    // The leader leaving takes their write rights with them.
    app(\Modules\Trips\Actions\RequestTransitions::class)->removeMember($this->amira->id, $this->amira->leader_id, $this->amira->leader_id);
    sayIn($c->id, $this->amira->leader_id)->assertStatus(403);
});
