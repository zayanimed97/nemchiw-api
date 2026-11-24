<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Billing\Actions\DecidePayment;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Billing\Models\Payment;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\StayOption;
use Modules\Media\Testing\Images;
use Modules\Shared\Events\PaymentDecided;
use Modules\Shared\Events\SubscriptionEnding;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-11-27T10:00:00Z'));
});

function renew($test, $user, int $months)
{
    return $test->withToken(tokenFor($user))
        ->post('/api/v1/me/centre/subscription/payments', ['months' => $months, 'receipt' => Images::upload(Images::jpeg())], ['Accept' => 'application/json']);
}

it('is not active without a subscription, so the centre takes no asks', function () {
    [$centre] = pins();
    unsubscribe($centre->id);

    expect(app(CentreSubscriptions::class)->isActive($centre->id))->toBeFalse();
    $this->getJson("/api/v1/centres/{$centre->id}/availability?checkIn=2026-12-05&nights=1")->assertJsonPath('bookable', false);
});

it('shows the manager the end date and the options', function () {
    [$centre, $hedi] = pins();
    app(CentreSubscriptions::class)->setUntil($centre->id, '2027-03-12', 'admin');

    $this->withToken(tokenFor($hedi))->getJson('/api/v1/me/centre/subscription')->assertOk()
        ->assertJson(['until' => '2027-03-12', 'active' => true, 'pending' => null,
            'options' => [['months' => 1, 'priceMillimes' => 60000], ['months' => 3, 'priceMillimes' => 170000], ['months' => 12, 'priceMillimes' => 600000]]]);
});

it('refuses someone who manages no centre', function () {
    $this->withToken(tokenFor(tripReady()))->getJson('/api/v1/me/centre/subscription')->assertStatus(403);
    renew($this, tripReady(), 3)->assertStatus(403);
});

it('extends from the current end when it is still ahead', function () {
    Event::fake([PaymentDecided::class]);
    [$centre, $hedi] = pins();
    app(CentreSubscriptions::class)->setUntil($centre->id, '2027-03-12', 'admin');

    renew($this, $hedi, 3)->assertOk()->assertJsonPath('pending.months', 3)->assertJsonPath('pending.priceMillimes', 170000);
    app(DecidePayment::class)->accept(Payment::query()->sole()->id, 'admin');

    expect(app(CentreSubscriptions::class)->untilOf($centre->id))->toBe('2027-06-12');
    Event::assertDispatched(PaymentDecided::class, fn (PaymentDecided $e) => $e->kind === 'subscription' && $e->until === '2027-06-12');
});

it('extends from today when it has already ended', function () {
    [$centre, $hedi] = pins();
    app(CentreSubscriptions::class)->setUntil($centre->id, '2026-10-01', 'admin');

    renew($this, $hedi, 1)->assertOk();
    app(DecidePayment::class)->accept(Payment::query()->sole()->id, 'admin');

    expect(app(CentreSubscriptions::class)->untilOf($centre->id))->toBe('2026-12-27');
});

it('keeps an accepted stay scannable after the end, and refuses new asks', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01T10:00:00Z'));
    [$booking, $token] = acceptedStay($this);
    app(CentreSubscriptions::class)->setUntil('pins-de-tabarka', '2026-11-05', 'admin');
    $this->travelTo(CarbonImmutable::parse('2026-11-06T10:00:00Z'));

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking->fresh())])->assertOk();
    $options = StayOption::query()->where('centre_id', 'pins-de-tabarka')->orderBy('position')->pluck('id')->all();
    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($options[1], $options[0], ['checkIn' => '2026-11-08']))
        ->assertStatus(409)->assertJsonPath('code', 'not_bookable');
});

it('reminds the manager 7 days and 1 day before the end, once each', function () {
    Event::fake([SubscriptionEnding::class]);
    [$centre] = pins();
    app(CentreSubscriptions::class)->setUntil($centre->id, '2026-12-04', 'admin');

    app(Tick::class)();
    app(Tick::class)();
    $this->travelTo(CarbonImmutable::parse('2026-12-03T10:00:00Z'));
    app(Tick::class)();

    Event::assertDispatchedTimes(SubscriptionEnding::class, 2);
    Event::assertDispatched(SubscriptionEnding::class, fn (SubscriptionEnding $e) => $e->daysLeft === 7 && $e->until === '2026-12-04');
    Event::assertDispatched(SubscriptionEnding::class, fn (SubscriptionEnding $e) => $e->daysLeft === 1);
});

it('never lets a renewal for other months erase a waiting one', function () {
    [, $hedi] = pins();
    renew($this, $hedi, 3)->assertOk();

    renew($this, $hedi, 12)->assertStatus(409)->assertJsonPath('code', 'payment_waiting');
    expect(Payment::query()->sole()->months)->toBe(3);
});

it('touches the centre when the subscription changes or lapses, so phones resync bookable', function () {
    [$centre, $hedi] = pins();
    $stamp = fn () => Centre::query()->find($centre->id)->updated_at->toIso8601String();

    $this->travel(1)->minutes();
    app(CentreSubscriptions::class)->setUntil($centre->id, '2026-11-30', 'admin');
    $afterSet = $stamp();
    expect($afterSet)->toBe(now()->toIso8601String());

    $this->travelTo(CarbonImmutable::parse('2026-12-01T09:00:00Z')); // the 30th was the last covered day
    app(Tick::class)();
    expect($stamp())->not->toBe($afterSet);
    $afterLapse = $stamp();
    $this->travel(1)->hours();
    app(Tick::class)();
    expect($stamp())->toBe($afterLapse); // once
});
