<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\BillingLine;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

/** Amira's stay (600 TND), scanned now. */
function scannedStay($test): array
{
    [$booking, $token, $hedi] = acceptedStay($test);
    $test->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();

    return [$booking, $token, $hedi];
}

it('writes one line for a scanned stay at the accepted total', function () {
    [$booking, , $hedi] = scannedStay($this);

    $line = BillingLine::query()->where('booking_id', $booking->id)->sole();

    expect($line->organiser_id)->toBe($hedi->id)
        ->and($line->price_tnd)->toBe(600)
        ->and($line->fee_millimes)->toBe(60000)
        ->and($line->month)->toBe('2026-11')
        ->and($line->trip_id)->toBeNull();
});

it('writes nothing twice when the event replays', function () {
    [$booking] = scannedStay($this);

    app(\Modules\Billing\Listeners\WriteStayLine::class)->handle(new \Modules\Shared\Events\BookingChanged($booking->id, 'pins-de-tabarka', $booking->leader_id, null, 'scanned', 'camper'));

    expect(BillingLine::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('keeps the line when a scanned booking is withdrawn', function () {
    [$booking, $token] = scannedStay($this);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/withdraw")->assertOk();

    expect(BillingLine::query()->where('booking_id', $booking->id)->exists())->toBeTrue();
});

it('hides an overdue centre from bookings', function () {
    [, , $camping, $cabin] = pins();
    $hedi = \Modules\Identity\Models\User::query()->where('first_name', 'Hedi')->sole();
    DB::table('billing_invoices')->insert([
        'id' => strtolower((string) Str::ulid()), 'organiser_id' => $hedi->id, 'month' => '2026-09', 'campers' => 1, 'total_millimes' => 5000,
        'status' => 'open', 'reference' => 'NMW-2026-09-BBBBBB', 'due_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))
        ->assertStatus(409)->assertJsonPath('code', 'not_bookable');
});

it('tells a centre manager their billing is a centre’s', function () {
    [, , $hedi] = scannedStay($this);

    $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/billing')->assertOk()
        ->assertJsonPath('kind', 'centre')->assertJsonPath('month.campers', 1)->assertJsonPath('month.feeMillimes', 60000);
});

it('keeps billing a former manager as a centre', function () {
    [, , $hedi] = scannedStay($this);

    app(\Modules\Centres\Actions\LinkManager::class)->unlink('pins-de-tabarka');

    $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/billing')->assertOk()
        ->assertJsonPath('kind', 'centre')->assertJsonPath('month.feeMillimes', 60000);
});
