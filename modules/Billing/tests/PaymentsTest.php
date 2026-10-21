<?php

use Illuminate\Support\Facades\Storage;
use Modules\Billing\Models\Payment;
use Modules\Media\Testing\Images;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->travelTo('2026-04-01 10:00:00');
    $this->organiser = tripReady(['first_name' => 'Momen']);
});

function sendReceipt($test, $user)
{
    return $test->withToken(tokenFor($user))
        ->post('/api/v1/me/billing/payments', ['receipt' => Images::upload(Images::jpeg())], ['Accept' => 'application/json']);
}

it('covers every open invoice and freezes the amount', function () {
    $feb = openInvoice($this->organiser->id, '2026-02', 52000, '2026-03-07 23:00:00.000');
    $mar = openInvoice($this->organiser->id, '2026-03', 75000);

    sendReceipt($this, $this->organiser)->assertOk();

    $payment = Payment::query()->sole();
    expect($payment->status)->toBe('pending')
        ->and($payment->amount_millimes)->toBe(127000)
        ->and($payment->invoices()->pluck('id')->sort()->values()->all())->toBe(collect([$feb->id, $mar->id])->sort()->values()->all());
});

it('replaces a waiting payment', function () {
    openInvoice($this->organiser->id);

    sendReceipt($this, $this->organiser)->assertOk();
    sendReceipt($this, $this->organiser)->assertOk();

    expect(Payment::query()->orderBy('created_at')->pluck('status')->all())->toBe(['replaced', 'pending']);
});

it('leaves an invoice issued later outside the waiting payment', function () {
    openInvoice($this->organiser->id, '2026-02', 52000, '2026-03-07 23:00:00.000');
    sendReceipt($this, $this->organiser)->assertOk();
    $mar = openInvoice($this->organiser->id, '2026-03');

    expect(Payment::query()->sole()->invoices()->pluck('id')->all())->not->toContain($mar->id);
});

it('refuses when nothing is owed', function () {
    sendReceipt($this, $this->organiser)->assertStatus(409)->assertJsonPath('code', 'nothing_owed');
});

it('keeps the receipt off the public disk', function () {
    openInvoice($this->organiser->id);

    sendReceipt($this, $this->organiser)->assertOk();

    $hash = Payment::query()->sole()->receipt_hash;
    Storage::disk('local')->assertExists("receipts/{$hash}.webp");
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('refuses a file that is not an image', function () {
    openInvoice($this->organiser->id);

    $this->withToken(tokenFor($this->organiser))
        ->post('/api/v1/me/billing/payments', ['receipt' => Images::upload('not an image', 'x.jpg')], ['Accept' => 'application/json'])
        ->assertStatus(422);
    expect(Payment::query()->count())->toBe(0);
});
