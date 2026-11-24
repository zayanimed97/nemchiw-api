<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Billing\Services\CreditLedger;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Spots\Models\Spot;
use Modules\Trips\Actions\CancelTrip;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;

beforeEach(function () {
    $this->travelTo('2026-10-12 10:00:00'); // Monday; the weekend camping starts in 5 days
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba', 'latitude' => 36.78, 'longitude' => 8.69]);
    fakeWeather();
    $this->momen = organiserWith(10);
    $this->tripId = $this->withToken(tokenFor($this->momen))->postJson('/api/v1/trips', weekendCamping())->assertCreated()->json('id');
});

function cancelWith($test, string $reason = 'Strong wind on Saturday, not safe on the cliffs.')
{
    return $test->withToken(tokenFor($test->momen))->postJson("/api/v1/trips/{$test->tripId}/cancel", ['reason' => $reason]);
}

function acceptSomeone($test): string
{
    $amira = tripReady(['first_name' => 'Amira', 'gender' => 'female']);
    $requestId = $test->withToken(tokenFor($amira))->postJson("/api/v1/trips/{$test->tripId}/requests", [])->json('myRequest.id');
    $test->withToken(tokenFor($test->momen))->postJson("/api/v1/requests/{$requestId}/accept")->assertOk();

    return $requestId;
}

it('gives the credits back when nobody was ever accepted', function () {
    $this->withToken(tokenFor($this->momen))->getJson("/api/v1/trips/{$this->tripId}/cancel-preview")
        ->assertOk()->assertJson(['refundable' => 4, 'refundReason' => 'none_accepted']);

    cancelWith($this)->assertOk()->assertJson(['refunded' => 4, 'refundReason' => 'none_accepted'])
        ->assertJsonPath('trip.status', 'cancelled')
        ->assertJsonPath('trip.cancelReason', 'Strong wind on Saturday, not safe on the cliffs.')
        ->assertJsonPath('trip.cancelledBy', 'organiser');
    expect(app(CreditLedger::class)->balance($this->momen->id))->toBe(10);
});

it('keeps the credits once someone was accepted, even after that request ended', function () {
    $requestId = acceptSomeone($this);
    $this->withToken(tokenFor($this->momen))->postJson("/api/v1/requests/{$requestId}/cancel")->assertOk();

    cancelWith($this)->assertOk()->assertJson(['refunded' => 0, 'refundReason' => null]);
    expect(app(CreditLedger::class)->balance($this->momen->id))->toBe(6);
});

it('gives the credits back when the weather turned to avoid since publishing', function () {
    acceptSomeone($this);
    fakeWeather(['2026-10-17' => 'avoid']);

    $this->withToken(tokenFor($this->momen))->getJson("/api/v1/trips/{$this->tripId}/cancel-preview")
        ->assertJson(['refundable' => 4, 'refundReason' => 'weather', 'weather' => 'ok'])
        ->assertJsonPath('then.0.verdict', 'good')
        ->assertJsonPath('now.0.verdict', 'avoid');
    cancelWith($this)->assertJson(['refunded' => 4, 'refundReason' => 'weather']);
    expect(DB::table('trip_weather_checks')->where('trip_id', $this->tripId)->orderBy('created_at')->pluck('reason')->all())->toBe(['create', 'cancel']);
});

it('keeps the credits when the forecast already said avoid at publishing', function () {
    fakeWeather(['2026-10-17' => 'avoid']);
    $id = $this->withToken(tokenFor($this->momen))->postJson('/api/v1/trips', weekendCamping(['title' => 'Second']))->json('id');
    $this->tripId = $id;
    acceptSomeone($this);

    cancelWith($this)->assertJson(['refunded' => 0, 'refundReason' => null]);
});

it('keeps the credits for an avoid day more than 7 days out', function () {
    acceptSomeone($this);
    $this->travelTo('2026-10-09 10:00:00');
    fakeWeather(['2026-10-17' => 'avoid']);

    cancelWith($this)->assertJson(['refunded' => 0]);
});

it('cancels without a refund when the forecast cannot be reached', function () {
    acceptSomeone($this);
    fakeWeather(down: true);

    $this->withToken(tokenFor($this->momen))->getJson("/api/v1/trips/{$this->tripId}/cancel-preview")
        ->assertJson(['refundable' => 0, 'refundReason' => null, 'weather' => 'unavailable']);
    cancelWith($this)->assertOk()->assertJson(['refunded' => 0])->assertJsonPath('trip.status', 'cancelled');
});

it('needs a reason of 10 to 300 characters', function (string $reason) {
    cancelWith($this, $reason)->assertStatus(422)->assertJsonValidationErrors('reason');
    expect(Trip::query()->find($this->tripId)->status)->toBe('published');
})->with(['blank' => ['        '], 'too short after trimming' => ['   too short   '], 'nine' => ['123456789'], 'too long' => [str_repeat('a', 301)]]);

it('refunds a system cancellation but not a ban or a take-down', function () {
    app(CancelTrip::class)(Trip::query()->find($this->tripId), 'system', 'system');
    expect(app(CreditLedger::class)->balance($this->momen->id))->toBe(10);

    $second = $this->withToken(tokenFor($this->momen))->postJson('/api/v1/trips', weekendCamping(['title' => 'Second']))->json('id');
    app(CancelTrip::class)(Trip::query()->find($second), 'admin', 'admin');
    expect(app(CreditLedger::class)->balance($this->momen->id))->toBe(6)
        ->and(Trip::query()->find($second)->cancelled_by)->toBe('admin');
});

it('tells every member of every open request why, and keeps the chat open a week', function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    $requestId = acceptSomeone($this);
    $amira = TripRequest::query()->find($requestId)->leader_id;
    PushToken::query()->create(['user_id' => $amira, 'token' => "ExponentPushToken[{$amira}]", 'platform' => 'android', 'locale' => 'en', 'last_seen_at' => now()]);

    cancelWith($this)->assertOk();

    $push = Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$amira}]")->last();
    expect($push['title'])->toBe('Trip cancelled · Cork oak weekend')
        ->and($push['body'])->toBe('Strong wind on Saturday, not safe on the cliffs.');
    $conversation = Conversation::query()->where('request_id', $requestId)->sole();
    $line = Message::query()->where('conversation_id', $conversation->id)->orderByDesc('id')->first();
    expect($line->system_key)->toBe('trip_cancelled')
        ->and($line->system_params)->toMatchArray(['name' => 'Momen', 'reason' => 'Strong wind on Saturday, not safe on the cliffs.'])
        ->and($conversation->fresh()->closes_at->toDateString())->toBe('2026-10-19');
});

it('gives no weather refund when the forecast could not be checked at publishing', function () {
    fakeWeather(down: true);
    $this->tripId = $this->withToken(tokenFor($this->momen))->postJson('/api/v1/trips', weekendCamping(['title' => 'Blind']))->json('id');
    acceptSomeone($this);
    fakeWeather(['2026-10-17' => 'avoid']);

    cancelWith($this)->assertJson(['refunded' => 0, 'refundReason' => null]);
});

it('shows the cancel reason only to the organiser and people who had a request', function () {
    $requestId = acceptSomeone($this);
    $amira = TripRequest::query()->find($requestId)->leader_id;
    cancelWith($this)->assertOk();

    $this->withToken(tokenFor(tripReady()))->getJson("/api/v1/trips/{$this->tripId}")->assertJsonPath('cancelReason', null);
    $this->getJson("/api/v1/trips/{$this->tripId}")->assertJsonPath('cancelReason', null);
    $this->withToken(tokenFor(User::find($amira)))->getJson("/api/v1/trips/{$this->tripId}")
        ->assertJsonPath('cancelReason', 'Strong wind on Saturday, not safe on the cliffs.');
});
