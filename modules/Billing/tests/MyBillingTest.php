<?php

use Illuminate\Support\Facades\Storage;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Services\Settings;
use Modules\Media\Testing\Images;
use Modules\Trips\Tests\Factories\TripFactory;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-04-03 10:00:00');
    $this->organiser = tripReady(['first_name' => 'Momen']);
});

function myBilling($test)
{
    return $test->withToken(tokenFor($test->organiser))->getJson('/api/v1/me/billing')->assertOk();
}

it('is clear with nothing open', function () {
    expect(myBilling($this)->json())->toMatchArray(['status' => 'clear', 'balanceMillimes' => 0, 'dueAt' => null, 'openInvoices' => [], 'payment' => null]);
});

it('is due with an open invoice before the 8th', function () {
    $invoice = openInvoice($this->organiser->id);

    $body = myBilling($this)->json();

    expect($body['status'])->toBe('due')
        ->and($body['balanceMillimes'])->toBe(75000)
        ->and($body['dueAt'])->toBe('2026-04-07T23:00:00.000Z')
        ->and($body['openInvoices'][0])->toBe([
            'id' => $invoice->id, 'month' => '2026-03', 'campers' => 15, 'totalMillimes' => 75000, 'collectedMillimes' => 0, 'status' => 'open',
            'dueAt' => '2026-04-07T23:00:00.000Z', 'paidAt' => null, 'reference' => $invoice->reference,
        ]);
});

it('is checking while a pending payment covers everything open', function () {
    paymentFor($this->organiser->id, [openInvoice($this->organiser->id)]);

    $body = myBilling($this)->json();

    expect($body['status'])->toBe('checking')
        ->and($body['payment'])->toMatchArray(['status' => 'pending', 'amountMillimes' => 75000, 'reason' => null]);
});

it('is overdue after the 8th', function () {
    openInvoice($this->organiser->id);
    $this->travelTo('2026-04-09 10:00:00');

    expect(myBilling($this)->json('status'))->toBe('overdue');
});

it('shows the latest rejection with its reason', function () {
    $payment = paymentFor($this->organiser->id, [openInvoice($this->organiser->id)], 'rejected');
    $payment->forceFill(['reason' => 'The receipt shows 57 TND, not 75.'])->save();

    expect(myBilling($this)->json('payment'))->toMatchArray(['id' => $payment->id, 'status' => 'rejected', 'reason' => 'The receipt shows 57 TND, not 75.'])
        ->and(myBilling($this)->json('status'))->toBe('due');
});

it('fills six trend months including empty ones', function () {
    linesFor($this->organiser->id, '2025-11', 4, 4500);
    linesFor($this->organiser->id, '2026-01', 9, 4500);
    linesFor($this->organiser->id, '2026-04', 2, 6000);
    linesFor($this->organiser->id, '2026-04', 1, 6000, ['voided_at' => '2026-04-02 10:00:00.000']);

    $body = myBilling($this)->json();

    expect($body['trend'])->toBe([
        ['month' => '2025-11', 'campers' => 4, 'feeMillimes' => 18000],
        ['month' => '2025-12', 'campers' => 0, 'feeMillimes' => 0],
        ['month' => '2026-01', 'campers' => 9, 'feeMillimes' => 40500],
        ['month' => '2026-02', 'campers' => 0, 'feeMillimes' => 0],
        ['month' => '2026-03', 'campers' => 0, 'feeMillimes' => 0],
        ['month' => '2026-04', 'campers' => 2, 'feeMillimes' => 12000],
    ])->and($body['month'])->toBe(['month' => '2026-04', 'campers' => 2, 'collectedMillimes' => 120000, 'feeMillimes' => 12000]);
});

it('hides the account until both details are set', function () {
    expect(myBilling($this)->json('account'))->toBeNull();
    app(Settings::class)->save(['feeBps' => 1000, 'rib' => '12345678901234567890', 'holderName' => null], 'admin');
    expect(myBilling($this)->json('account'))->toBeNull();
    app(Settings::class)->save(['feeBps' => 1000, 'rib' => '12345678901234567890', 'holderName' => 'A Name'], 'admin');
    expect(myBilling($this)->json('account'))->toBe(['rib' => '12345678901234567890', 'holderName' => 'A Name']);
});

it('answers the state after a receipt', function () {
    openInvoice($this->organiser->id);

    $this->withToken(tokenFor($this->organiser))
        ->post('/api/v1/me/billing/payments', ['receipt' => Images::upload(Images::jpeg())], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('status', 'checking');
});

it('groups invoice lines by trip', function () {
    $hike = TripFactory::new()->create(['organiser_id' => $this->organiser->id, 'title' => 'Zaghouan aqueduct hike']);
    $cliffs = TripFactory::new()->create(['organiser_id' => $this->organiser->id, 'title' => 'El Haouaria cliffs']);
    linesFor($this->organiser->id, '2026-03', 8, 6000, ['trip_id' => $hike->id]);
    linesFor($this->organiser->id, '2026-03', 6, 4500, ['trip_id' => $cliffs->id]);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();
    $invoice = Invoice::query()->sole();

    $body = $this->withToken(tokenFor($this->organiser))->getJson("/api/v1/me/billing/invoices/{$invoice->id}")->assertOk()->json();

    expect($body['invoice']['totalMillimes'])->toBe(75000)
        ->and($body['invoice']['collectedMillimes'])->toBe(750000)
        ->and(collect($body['trips'])->map(fn ($t) => [$t['title'], $t['campers'], $t['feeMillimes']])->sortBy(0)->values()->all())
        ->toBe([['El Haouaria cliffs', 6, 4500], ['Zaghouan aqueduct hike', 8, 6000]]);
});

it('refuses another organiser\'s invoice', function () {
    $invoice = openInvoice(tripReady()->id);

    $this->withToken(tokenFor($this->organiser))->getJson("/api/v1/me/billing/invoices/{$invoice->id}")->assertNotFound();
});

it('needs a session', function () {
    $this->getJson('/api/v1/me/billing')->assertUnauthorized();
});
