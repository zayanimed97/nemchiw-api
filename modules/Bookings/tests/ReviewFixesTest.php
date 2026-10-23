<?php

use Carbon\CarbonImmutable;
use Modules\Billing\Models\BillingLine;
use Modules\Bookings\Models\Booking;
use Modules\Centres\Actions\LinkManager;
use Modules\Identity\Contracts\Accounts;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('gives accepted bookings a new code when the manager changes', function () {
    [$booking, $token] = acceptedStay($this);
    $oldCode = stayCode($booking);

    app(LinkManager::class)->unlink('pins-de-tabarka');
    app(LinkManager::class)->link('pins-de-tabarka', tripReady()->id);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => $oldCode])->assertStatus(422);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking->fresh())])->assertOk();
});

it('refuses a scan while the centre has no manager', function () {
    [$booking, $token] = acceptedStay($this);
    app(LinkManager::class)->unlink('pins-de-tabarka');

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking->fresh())])
        ->assertStatus(409)->assertJsonPath('code', 'not_bookable');
    expect(BillingLine::query()->count())->toBe(0);
});

it('refuses the same option twice in one request', function () {
    [, , $camping, $cabin] = pins(['default_allocation' => 1]);

    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]],
    ]))->assertStatus(422);
});

it('keeps a finished stay from being withdrawn or cancelled', function () {
    [$booking, $token, $hedi] = acceptedStay($this);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-11-08 09:00', 'Africa/Tunis')); // check-out day

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/withdraw")->assertStatus(409);
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$booking->id}/cancel")->assertStatus(409);
    expect($booking->fresh()->status)->toBe('joined');
});

it('closes a banned camper’s open bookings with no record', function () {
    [$booking] = acceptedStay($this);

    app(Accounts::class)->ban($booking->leader_id, 'abuse', 'admin-1');

    expect(Booking::query()->find($booking->id))->status->toBe('closed')->ended_by->toBe('admin');
});

it('takes a centre off bookings while its manager is banned', function () {
    [, $hedi, $camping, $cabin] = pins();

    app(Accounts::class)->ban($hedi->id, 'abuse', 'admin-1');

    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))
        ->assertStatus(409)->assertJsonPath('code', 'not_bookable');
});

it('makes a party booking cover every member', function () {
    [, , $camping, $cabin] = pins();
    $amira = tripReady();
    $party = makeParty($this, $amira);
    joinParty($this, $party, tripReady());
    joinParty($this, $party, tripReady());

    $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id, [
        'partyId' => $party->id, 'people' => 2, 'lines' => [['optionId' => $camping->id, 'quantity' => 2]],
    ]))->assertStatus(422)->assertJsonPath('code', 'group_does_not_fit');
});
