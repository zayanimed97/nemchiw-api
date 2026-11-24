<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Billing\Actions\DecidePayment;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\CreditLedger;
use Modules\Billing\Services\Settings;
use Modules\Shared\Events\PaymentDecided;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo(CarbonImmutable::parse('2026-11-27T10:00:00Z'));
    $this->momen = creditsOrganiser(['first_name' => 'Momen']);
});

it('answers a new organiser with nothing and the packs', function () {
    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')->assertOk()
        ->assertJson([
            'balance' => 0, 'expiring' => null, 'pending' => null, 'entries' => [], 'account' => null,
            'packs' => [['credits' => 2, 'priceMillimes' => 50000], ['credits' => 8, 'priceMillimes' => 180000], ['credits' => 20, 'priceMillimes' => 400000]],
        ]);
});

it('shows the account once the team has set it', function () {
    app(Settings::class)->save(['rib' => '12345678901234567890', 'holderName' => 'Nemchiw SARL'], 'admin');

    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')
        ->assertJsonPath('account', ['rib' => '12345678901234567890', 'holderName' => 'Nemchiw SARL']);
});

it('freezes the pack and its price when the receipt is sent', function () {
    buyPack($this, $this->momen, creditPack(8)->id)->assertOk()
        ->assertJsonPath('pending.credits', 8)
        ->assertJsonPath('pending.priceMillimes', 180000)
        ->assertJsonPath('pending.status', 'pending');
    creditPack(8)->update(['price_millimes' => 200000]);

    $payment = Payment::query()->sole();
    expect($payment->kind)->toBe('credits')
        ->and($payment->credits)->toBe(8)
        ->and($payment->price_millimes)->toBe(180000)
        ->and($payment->reference)->toBe('NMW-'.strtoupper(substr($this->momen->id, -6)));
});

it('refuses a purchase from someone who is not certified', function () {
    buyPack($this, tripReady(), creditPack(2)->id)->assertStatus(403);
});

it('refuses an unknown or inactive pack', function () {
    creditPack(2)->update(['active' => false]);

    buyPack($this, $this->momen, creditPack(2)->id)->assertStatus(422);
    buyPack($this, $this->momen, 'nope')->assertStatus(422);
});

it('replaces the receipt of a waiting purchase of the same pack', function () {
    buyPack($this, $this->momen, creditPack(8)->id)->assertOk();
    buyPack($this, $this->momen, creditPack(8)->id)->assertOk();

    expect(Payment::query()->orderBy('created_at')->orderBy('id')->pluck('status')->all())->toBe(['replaced', 'pending']);
});

it('never lets a different purchase erase a waiting one (each is its own transfer)', function () {
    buyPack($this, $this->momen, creditPack(2)->id)->assertOk();

    buyPack($this, $this->momen, creditPack(20)->id)->assertStatus(409)->assertJsonPath('code', 'payment_waiting');
    expect(Payment::query()->sole()->only(['status', 'credits']))->toBe(['status' => 'pending', 'credits' => 2]);
    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')->assertJsonPath('pending.packId', creditPack(2)->id);
});

it('adds the credits when the team accepts, lasting 12 months', function () {
    Event::fake([PaymentDecided::class]);
    buyPack($this, $this->momen, creditPack(8)->id);

    app(DecidePayment::class)->accept(Payment::query()->sole()->id, 'admin-1');

    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')
        ->assertJsonPath('balance', 8)
        ->assertJsonPath('pending', null)
        ->assertJsonPath('entries.0.kind', 'purchase')
        ->assertJsonPath('entries.0.delta', 8)
        ->assertJsonPath('entries.0.priceMillimes', 180000)
        ->assertJsonPath('entries.0.expiresAt', '2027-11-27T10:00:00.000Z');
    Event::assertDispatched(PaymentDecided::class, fn (PaymentDecided $e) => $e->status === 'accepted' && $e->kind === 'credits' && $e->credits === 8 && $e->balance === 8);
});

it('adds nothing when the team rejects, and shows the reason', function () {
    Event::fake([PaymentDecided::class]);
    buyPack($this, $this->momen, creditPack(8)->id);

    app(DecidePayment::class)->reject(Payment::query()->sole()->id, 'The receipt shows 57 TND', 'admin-1');

    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')
        ->assertJsonPath('balance', 0)
        ->assertJsonPath('pending.status', 'rejected')
        ->assertJsonPath('pending.reason', 'The receipt shows 57 TND');
    Event::assertDispatched(PaymentDecided::class, fn (PaymentDecided $e) => $e->status === 'rejected' && $e->kind === 'credits');
});

it('mentions the soonest expiry only within 30 days', function () {
    app(CreditLedger::class)->grant($this->momen->id, 4, 'purchase', CarbonImmutable::now()->addDays(20), null, null, null);
    app(CreditLedger::class)->grant($this->momen->id, 8, 'purchase', CarbonImmutable::now()->addDays(40), null, null, null);

    $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')
        ->assertJsonPath('balance', 12)
        ->assertJsonPath('expiring', ['credits' => 4, 'expiresAt' => '2026-12-17T10:00:00.000Z']);
});

it('gives the organiser one reference to write on every transfer, known before sending', function () {
    $reference = $this->withToken(tokenFor($this->momen))->getJson('/api/v1/me/credits')->json('reference');

    expect($reference)->toBe('NMW-'.strtoupper(substr($this->momen->id, -6)));
    buyPack($this, $this->momen, creditPack(2)->id);
    buyPack($this, $this->momen, creditPack(8)->id);
    expect(Payment::query()->pluck('reference')->unique()->values()->all())->toBe([$reference]);
});
