<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Billing\Actions\DecidePayment;
use Modules\Billing\Actions\MarkPaid;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Actions\VoidLine;
use Modules\Billing\Contracts\BillingStanding;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Shared\Events\PaymentDecided;

beforeEach(function () {
    Event::fake([PaymentDecided::class]);
    $this->organiser = strtolower((string) Str::ulid());
    $this->travelTo('2026-04-09 10:00:00');
});

it('accepts: every covered invoice is paid and the organiser is no longer overdue', function () {
    $feb = openInvoice($this->organiser, '2026-02', 52000, '2026-03-07 23:00:00.000');
    $mar = openInvoice($this->organiser);
    $payment = paymentFor($this->organiser, [$feb, $mar], 'rejected');
    $payment->forceFill(['status' => 'pending'])->save();

    app(DecidePayment::class)->accept($payment->id, 'admin-1');

    expect($payment->fresh()->status)->toBe('accepted')
        ->and($feb->fresh()->only(['status', 'paid_by']))->toBe(['status' => 'paid', 'paid_by' => 'payment'])
        ->and($mar->fresh()->paid_at)->not->toBeNull()
        ->and(app(BillingStanding::class)->isOverdue($this->organiser))->toBeFalse();
    Event::assertDispatched(PaymentDecided::class, fn (PaymentDecided $e) => $e->organiserId === $this->organiser
        && $e->paymentId === $payment->id && $e->status === 'accepted' && $e->months === ['2026-02', '2026-03']);
});

it('rejects with a reason and keeps the invoices open', function () {
    $invoice = openInvoice($this->organiser);
    $payment = paymentFor($this->organiser, [$invoice]);

    app(DecidePayment::class)->reject($payment->id, 'The receipt shows 57 TND, not 75.', 'admin-1');

    expect($payment->fresh()->only(['status', 'reason', 'decided_by']))->toBe(['status' => 'rejected', 'reason' => 'The receipt shows 57 TND, not 75.', 'decided_by' => 'admin-1'])
        ->and($invoice->fresh()->status)->toBe('open');
    Event::assertDispatched(PaymentDecided::class, fn (PaymentDecided $e) => $e->status === 'rejected');
});

it('refuses to decide twice', function () {
    $payment = paymentFor($this->organiser, [openInvoice($this->organiser)]);
    app(DecidePayment::class)->accept($payment->id, 'admin-1');

    app(DecidePayment::class)->reject($payment->id, 'late', 'admin-1');
})->throws(InvalidArgumentException::class);

it('marks an invoice paid without a receipt', function () {
    $invoice = openInvoice($this->organiser);

    app(MarkPaid::class)($invoice->id, 'admin-1');

    expect($invoice->fresh()->only(['status', 'paid_by']))->toBe(['status' => 'paid', 'paid_by' => 'admin']);
    Event::assertNotDispatched(PaymentDecided::class);
});

it('voids a line and recounts its open invoice', function () {
    linesFor($this->organiser, '2026-03', 3, 6000);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();
    $line = BillingLine::query()->first();

    app(VoidLine::class)($line->id, 'Wrong person scanned', 'admin-1');

    expect($line->fresh()->void_reason)->toBe('Wrong person scanned')
        ->and(Invoice::query()->sole()->only(['campers', 'total_millimes', 'status']))->toBe(['campers' => 2, 'total_millimes' => 12000, 'status' => 'open']);
});

it('closes an invoice left at zero', function () {
    linesFor($this->organiser, '2026-03', 1, 6000);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();

    app(VoidLine::class)(BillingLine::query()->sole()->id, 'Dispute upheld', 'admin-1');

    expect(Invoice::query()->sole()->only(['total_millimes', 'status', 'paid_by']))->toBe(['total_millimes' => 0, 'status' => 'paid', 'paid_by' => 'admin']);
});

it('refuses to void a line on a paid invoice', function () {
    linesFor($this->organiser, '2026-03', 1, 6000);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();
    app(MarkPaid::class)(Invoice::query()->sole()->id, 'admin-1');

    app(VoidLine::class)(BillingLine::query()->sole()->id, 'too late', 'admin-1');
})->throws(InvalidArgumentException::class);

it('keeps a voided unbilled line off the next invoice', function () {
    $this->travelTo('2026-03-20 10:00:00');
    linesFor($this->organiser, '2026-03', 2, 6000);
    app(VoidLine::class)(BillingLine::query()->first()->id, 'Dispute upheld', 'admin-1');
    $this->travelTo('2026-04-01 08:00:00');

    app(Tick::class)();

    expect(Invoice::query()->sole()->campers)->toBe(1);
});
