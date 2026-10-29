<?php

use Carbon\CarbonImmutable;
use Modules\Bookings\Models\Booking;
use Modules\Centres\Actions\LinkManager;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Trips\Tests\Factories\TripFactory;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('opens a conversation with the camper’s note when they ask', function () {
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady();
    $id = $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->json('booking.id');

    $conversation = Conversation::query()->where('booking_id', $id)->firstOrFail();

    expect($conversation->camper_id)->toBe($amira->id)
        ->and($conversation->organiser_id)->toBe($hedi->id)
        ->and($conversation->trip_kind)->toBe('stay')
        ->and(Message::query()->where('conversation_id', $conversation->id)->where('kind', 'text')->value('body'))->toBe('Near the showers?');
});

it('gives a stay’s conversation the booking’s status, not a deleted account', function () {
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady();
    $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->assertOk();

    $this->withToken(tokenFor($amira))->getJson('/api/v1/me/conversations')->assertOk()
        ->assertJsonPath('data.0.requestStatus', 'pending')
        ->assertJsonPath('data.0.other.firstName', 'Hedi');
    $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/conversations')->assertOk()
        ->assertJsonPath('data.0.requestStatus', 'pending');
});

it('lists the changes when the centre accepts with changes', function () {
    [, $hedi, $camping, $cabin, , $lunch] = pins();
    $id = $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, ['extras' => [['extraId' => $lunch->id, 'quantity' => 6]]]))->json('booking.id');
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]],
        'extras' => [['extraId' => $lunch->id, 'quantity' => 6, 'priceTnd' => 12]],
    ])->assertOk();

    // Time is frozen, so lines share a timestamp: look for the line itself.
    expect(Message::query()->where('kind', 'system')->pluck('system_key')->all())->toContain('stay_accepted_changes')
        ->not->toContain('accepted');
});

it('adds party members as readers of a party booking', function () {
    [, , $camping, $cabin] = pins();
    $amira = tripReady();
    $anas = tripReady();
    $party = makeParty($this, $amira);
    joinParty($this, $party, $anas);

    $id = $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, ['partyId' => $party->id]))
        ->assertOk()->json('booking.id');

    $conversation = Conversation::query()->where('booking_id', $id)->firstOrFail();
    expect($conversation->isParticipant($anas->id))->toBeTrue()
        ->and(Booking::query()->find($id)->members()->pluck('user_id')->sort()->values()->all())->toBe(collect([$amira->id, $anas->id])->sort()->values()->all());
});

it('keeps a party with an open booking from asking for a trip', function () {
    [, , $camping, $cabin] = pins();
    $amira = tripReady();
    $party = makeParty($this, $amira);
    $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, ['partyId' => $party->id]))->assertOk();
    $trip = TripFactory::new()->create();

    $this->withToken(tokenFor($amira))->postJson("/api/v1/trips/{$trip->id}/requests", ['partyId' => $party->id])
        ->assertStatus(409)->assertJsonPath('code', 'party_busy');
});

it('only lets the party leader book for the party', function () {
    [, , $camping, $cabin] = pins();
    $amira = tripReady();
    $anas = tripReady();
    $party = makeParty($this, $amira);
    joinParty($this, $party, $anas);

    $this->withToken(tokenFor($anas))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, ['partyId' => $party->id]))
        ->assertStatus(403)->assertJsonPath('code', 'not_leader');
});

it('hands open bookings, their codes and chats to a new manager', function () {
    [$booking, , $hedi] = acceptedStay($this);
    $conversation = Conversation::query()->where('booking_id', $booking->id)->firstOrFail();
    $sonia = tripReady(['first_name' => 'Sonia']);

    app(LinkManager::class)->unlink('pins-de-tabarka');
    app(LinkManager::class)->link('pins-de-tabarka', $sonia->id);

    expect($conversation->fresh()->organiser_id)->toBe($sonia->id);
    $this->withToken(tokenFor($sonia))->getJson('/api/v1/me/centre')->assertJsonPath('centre.bookings.0.id', $booking->id)
        ->assertJsonPath('centre.bookings.0.codeSecret', fn ($s) => is_string($s));
    $this->withToken(tokenFor($hedi))->getJson("/api/v1/conversations/{$conversation->id}/messages")->assertStatus(403);
});
