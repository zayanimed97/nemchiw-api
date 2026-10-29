<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\Models\Booking;
use Modules\Centres\Models\StayOption;
use Modules\Shared\Events\BookingChanged;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

function ask($test, string $token, array $body)
{
    return $test->withToken($token)->postJson('/api/v1/centres/pins-de-tabarka/bookings', $body);
}

it('asks, then the centre accepts', function () {
    Event::fake([BookingChanged::class]);
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady();

    $id = ask($this, tokenFor($amira), stayAsk($cabin->id, $camping->id))->assertOk()
        ->assertJsonPath('booking.status', 'pending')->json('booking.id');
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => [],
    ])->assertOk()->assertJsonPath('booking.status', 'accepted')->assertJsonPath('booking.totalTnd', 600);

    Event::assertDispatched(BookingChanged::class, fn ($e) => $e->change === 'asked' && $e->managerId === $hedi->id);
    Event::assertDispatched(BookingChanged::class, fn ($e) => $e->change === 'accepted' && $e->by === 'centre');
});

it('adds the entry fee for everyone, every night, frozen when asked', function () {
    [$centre, $hedi, $camping, $cabin] = pins();
    $centre->forceFill(['entry_fee_tnd' => 25])->save();
    $id = ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->assertOk()
        ->assertJsonPath('booking.entryFeeTnd', 25)->json('booking.id');
    $centre->forceFill(['entry_fee_tnd' => 40])->save();

    // 6 people × 25 × 2 nights + the cabin and 2 camping × 2 nights.
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", ['lines' => [], 'extras' => []])
        ->assertOk()->assertJsonPath('booking.totalTnd', 300 + 600);
});

it('refuses today after 13:00 Tunis', function () {
    [, , $camping, $cabin] = pins();
    $token = tokenFor(tripReady());

    $this->travelTo(CarbonImmutable::parse('2026-11-06 12:00:01', 'UTC')); // 13:00:01 in Tunis
    ask($this, $token, stayAsk($cabin->id, $camping->id))->assertStatus(409)->assertJsonPath('code', 'too_late_for_today');

    $this->travelTo(CarbonImmutable::parse('2026-11-06 11:59:59', 'UTC'));
    ask($this, $token, stayAsk($cabin->id, $camping->id))->assertOk();
});

it('refuses a check-in in the past', function () {
    [, , $camping, $cabin] = pins();

    ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id, ['checkIn' => '2026-11-01']))->assertStatus(422);
});

it('lets only one of two accepts take the last cabin', function () {
    [, $hedi, $camping, $cabin] = pins(['default_allocation' => 1]);
    $first = ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->json('booking.id');
    $second = ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->json('booking.id');
    $body = ['lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => []];

    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$first}/accept", $body)->assertOk();
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$second}/accept", $body)->assertStatus(409)->assertJsonPath('code', 'no_room');
});

it('refuses an ask beyond what is left', function () {
    [, , $camping, $cabin] = pins(['default_allocation' => 0]);

    ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->assertStatus(409)->assertJsonPath('code', 'no_room');
});

it('refuses a group that does not fit', function () {
    [, , , $cabin] = pins();

    ask($this, tokenFor(tripReady()), stayAsk($cabin->id, '', ['lines' => [['optionId' => $cabin->id, 'quantity' => 1]]]))
        ->assertStatus(422)->assertJsonPath('code', 'group_does_not_fit');
});

it('refuses a second open booking at the same centre for overlapping nights', function () {
    [, , $camping, $cabin] = pins();
    $token = tokenFor(tripReady());
    ask($this, $token, stayAsk($cabin->id, $camping->id))->assertOk();

    ask($this, $token, stayAsk($cabin->id, $camping->id, ['checkIn' => '2026-11-07']))->assertStatus(409)->assertJsonPath('code', 'already_booked');
});

it('refuses when the centre is not bookable', function () {
    [$centre, , $camping, $cabin] = pins();
    $centre->forceFill(['bookings_off_at' => now()])->save();

    ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->assertStatus(409)->assertJsonPath('code', 'not_bookable');
});

it('freezes prices at accept', function () {
    [, $hedi, $camping, $cabin, , $lunch] = pins();
    $id = ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id, ['extras' => [['extraId' => $lunch->id, 'quantity' => 6]]]))->json('booking.id');
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]],
        'extras' => [['extraId' => $lunch->id, 'quantity' => 6, 'priceTnd' => 12]],
    ])->assertOk()->assertJsonPath('booking.totalTnd', 600 + 6 * 12 * 2);

    StayOption::query()->whereKey($cabin->id)->update(['price_tnd' => 400]);

    expect(Booking::query()->find($id)->total_tnd)->toBe(744)
        ->and(Booking::query()->find($id)->after_changes)->toBeTrue();
});

it('flags a withdrawal after changes', function () {
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady();
    $id = ask($this, tokenFor($amira), stayAsk($cabin->id, $camping->id))->json('booking.id');
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 2], ['optionId' => $camping->id, 'quantity' => 0]], 'extras' => [],
    ])->assertOk();

    $this->withToken(tokenFor($amira))->postJson("/api/v1/bookings/{$id}/withdraw")->assertOk()->assertJsonPath('booking.status', 'withdrawn');

    $booking = Booking::query()->find($id);
    expect($booking->withdrawn_from)->toBe('accepted')->and($booking->after_changes)->toBeTrue();
});

it('records a centre cancellation', function () {
    [, $hedi, $camping, $cabin] = pins();
    $id = ask($this, tokenFor(tripReady()), stayAsk($cabin->id, $camping->id))->json('booking.id');
    $body = ['lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => []];
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", $body);

    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/cancel")->assertOk();

    expect(Booking::query()->find($id))->status->toBe('cancelled')->ended_by->toBe('centre');
});

it('lets only the owner answer and only the camper withdraw', function () {
    [, , $camping, $cabin] = pins();
    $amira = tripReady();
    $id = ask($this, tokenFor($amira), stayAsk($cabin->id, $camping->id))->json('booking.id');

    $this->withToken(tokenFor($amira))->postJson("/api/v1/bookings/{$id}/decline")->assertStatus(403);
    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/bookings/{$id}/withdraw")->assertStatus(403);
});

it('refuses places the group would leave empty', function () {
    [, , $camping, $cabin] = pins();
    $token = tokenFor(tripReady());

    // The cabin for 4 holds all four: the two camping places would be paid for and empty.
    ask($this, $token, stayAsk($cabin->id, $camping->id, ['people' => 4]))
        ->assertStatus(422)->assertJsonPath('code', 'more_places_than_people');
    ask($this, $token, stayAsk($cabin->id, $camping->id, ['people' => 1, 'lines' => [['optionId' => $camping->id, 'quantity' => 3]]]))
        ->assertStatus(422)->assertJsonPath('code', 'more_places_than_people');
    // A unit sleeping fewer than it holds is fine.
    ask($this, $token, stayAsk($cabin->id, $camping->id, ['people' => 3, 'lines' => [['optionId' => $cabin->id, 'quantity' => 1]]]))->assertOk();
});

it('refuses nights in a month the centre is closed', function () {
    [$centre, , $camping, $cabin] = pins();
    $centre->forceFill(['open_months' => [4, 5, 6, 7, 8, 9, 10, 11]])->save();
    $token = tokenFor(tripReady());

    ask($this, $token, stayAsk($cabin->id, $camping->id, ['checkIn' => '2026-11-30']))
        ->assertStatus(409)->assertJsonPath('code', 'centre_closed');
    ask($this, $token, stayAsk($cabin->id, $camping->id, ['checkIn' => '2026-11-28']))->assertOk();
});
