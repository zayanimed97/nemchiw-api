<?php

use Carbon\CarbonImmutable;
use Modules\Bookings\Models\Booking;
use Modules\Centres\Models\AllocationRule;
use Modules\Identity\Contracts\CampCounts;
use Modules\Trips\Services\HostedRequests;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('shows the code secret only to the centre', function () {
    [$booking, $amiraToken, $hedi] = acceptedStay($this);

    $hosted = $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre')->assertOk()->json('centre.bookings.0');
    $mine = $this->withToken($amiraToken)->getJson('/api/v1/me/stays')->assertOk()->json('stays.0');

    expect($hosted['id'])->toBe($booking->id)
        ->and($hosted['codeSecret'])->toBeString()
        ->and($hosted['camper']['firstName'])->toBe('Sami')
        ->and($hosted['history'])->toHaveKeys(['tripsJoined', 'staysJoined', 'withdrawals'])
        ->and($mine['id'])->toBe($booking->id)
        ->and($mine)->not->toHaveKey('codeSecret')
        ->and($mine['centre']['name'])->toBe(['ar' => 'مخيّم تجربة', 'fr' => 'Centre test', 'en' => 'Test centre']);
});

it('shows the booker’s private details to the centre only after the scan', function () {
    [$booking, $amiraToken, $hedi] = acceptedStay($this);
    expect($this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre')->json('centre.bookings.0.bookerDetails'))->toBeNull();

    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();

    expect($this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre')->json('centre.bookings.0.bookerDetails'))
        ->toMatchArray(['lastName' => 'Ben Salah']);
});

it('counts a finished stay in campsCount', function () {
    [$booking, $amiraToken] = acceptedStay($this);
    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();
    $userId = $booking->leader_id;

    expect(app(CampCounts::class)->for($userId))->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2026-11-08 13:00', 'Africa/Tunis')); // after check-out

    expect(app(CampCounts::class)->for($userId))->toBe(1);
});

it('shows stay withdrawals in an organiser’s camper history', function () {
    [$booking, $amiraToken] = acceptedStay($this);
    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/withdraw")->assertOk();

    expect(app(HostedRequests::class)->history($booking->leader_id))
        ->toMatchArray(['tripsJoined' => 0, 'staysJoined' => 0, 'withdrawals' => ['pending' => 0, 'accepted' => 1, 'joined' => 0]]);
});

it('does not count a withdrawal after changes against the camper', function () {
    [$booking, $amiraToken] = acceptedStay($this);
    Booking::query()->whereKey($booking->id)->update(['after_changes' => true]);
    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/withdraw")->assertOk();

    expect(app(HostedRequests::class)->history($booking->leader_id)['withdrawals']['accepted'])->toBe(0);
});

it('lays out the nights ahead with what is held and the exceptions', function () {
    [, , $hedi] = acceptedStay($this);
    $cabin = Booking::query()->first()->lines()->where('unit', 'unit')->value('option_id');
    AllocationRule::query()->create(['centre_id' => 'pins-de-tabarka', 'starts_on' => '2026-11-07', 'ends_on' => '2026-11-07', 'places' => 2, 'option_ids' => [$cabin]]);

    $days = $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre/nights?from=2026-11-06&days=3')->assertOk()->json('days');

    expect($days)->toHaveCount(3)
        ->and($days[0]['options'][$cabin])->toBe(['allocation' => 3, 'held' => 1, 'exception' => false])
        ->and($days[1]['options'][$cabin])->toBe(['allocation' => 2, 'held' => 1, 'exception' => true])
        ->and($days[2]['options'][$cabin]['held'])->toBe(0);
});

it('caps the nights asked at 62', function () {
    [, , $hedi] = acceptedStay($this);

    $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre/nights?from=2026-11-06&days=90')->assertStatus(422);
});
