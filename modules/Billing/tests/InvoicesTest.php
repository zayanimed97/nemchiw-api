<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Shared\Events\InvoiceIssued;
use Modules\Shared\Events\InvoiceReminderDue;

beforeEach(function () {
    Event::fake([InvoiceIssued::class, InvoiceReminderDue::class]);
    $this->organiser = strtolower((string) Str::ulid());
});

it('issues nothing before 09:00 Tunis on the 1st', function () {
    linesFor($this->organiser, '2026-03', 14);
    $this->travelTo('2026-04-01 07:59:00'); // 08:59 in Tunis

    expect(app(Tick::class)()['issued'])->toBe(0);
    Event::assertNotDispatched(InvoiceIssued::class);
});

it('issues last month at 09:00 Tunis', function () {
    linesFor($this->organiser, '2026-03', 8, 6000);
    linesFor($this->organiser, '2026-03', 6, 4500);
    $this->travelTo('2026-04-01 08:00:00');

    expect(app(Tick::class)()['issued'])->toBe(1);

    $invoice = Invoice::query()->sole();
    expect($invoice->only(['organiser_id', 'month', 'campers', 'total_millimes', 'status']))->toBe([
        'organiser_id' => $this->organiser, 'month' => '2026-03', 'campers' => 14, 'total_millimes' => 75000, 'status' => 'open',
    ])->and($invoice->due_at->utc()->format('Y-m-d H:i:s'))->toBe('2026-04-07 23:00:00')
        ->and($invoice->reference)->toMatch('/^NMW-2026-03-[A-Z2-9]{6}$/')
        ->and(BillingLine::query()->whereNull('invoice_id')->count())->toBe(0);
    Event::assertDispatchedTimes(InvoiceIssued::class, 1);
    Event::assertDispatched(InvoiceIssued::class, fn (InvoiceIssued $e) => $e->organiserId === $this->organiser
        && $e->invoiceId === $invoice->id && $e->month === '2026-03' && $e->totalMillimes === 75000 && $e->amount === '75'
        && $e->dueAt === '2026-04-07T23:00:00.000Z');
});

it('issues once however often it runs', function () {
    linesFor($this->organiser, '2026-03', 2);
    $this->travelTo('2026-04-01 08:00:00');

    app(Tick::class)();

    expect(app(Tick::class)()['issued'])->toBe(0)->and(Invoice::query()->count())->toBe(1);
});

it('leaves voided lines and the running month out', function () {
    linesFor($this->organiser, '2026-03', 2);
    linesFor($this->organiser, '2026-03', 1, 6000, ['voided_at' => '2026-03-20 10:00:00.000']);
    linesFor($this->organiser, '2026-04', 1, 6000, ['scanned_at' => '2026-04-01 06:00:00.000']);
    $this->travelTo('2026-04-01 08:00:00');

    app(Tick::class)();

    expect(Invoice::query()->sole()->campers)->toBe(2)
        ->and(BillingLine::query()->whereNull('invoice_id')->count())->toBe(2);
});

it('issues no invoice for an organiser with no lines', function () {
    $this->travelTo('2026-04-01 08:00:00');

    expect(app(Tick::class)()['issued'])->toBe(0)->and(Invoice::query()->count())->toBe(0);
});

it('catches up a month it missed', function () {
    linesFor($this->organiser, '2026-02', 1);
    linesFor($this->organiser, '2026-03', 1);
    $this->travelTo('2026-04-02 08:00:00');

    app(Tick::class)();

    expect(Invoice::query()->orderBy('month')->pluck('month')->all())->toBe(['2026-02', '2026-03']);
});

it('reminds once from the 6th at 09:00', function () {
    linesFor($this->organiser, '2026-03', 2);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();

    $this->travelTo('2026-04-06 07:59:00');
    expect(app(Tick::class)()['reminded'])->toBe(0);
    $this->travelTo('2026-04-06 08:00:00');
    expect(app(Tick::class)()['reminded'])->toBe(1);
    expect(app(Tick::class)()['reminded'])->toBe(0);
    Event::assertDispatched(InvoiceReminderDue::class, fn (InvoiceReminderDue $e) => $e->amount === '12' && $e->month === '2026-03');
});

it('does not remind when a payment waits', function () {
    linesFor($this->organiser, '2026-03', 2);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();
    $payment = Payment::query()->create(['organiser_id' => $this->organiser, 'amount_millimes' => 12000, 'receipt_hash' => str_repeat('a', 32), 'status' => 'pending']);
    DB::table('billing_payment_invoice')->insert(['payment_id' => $payment->id, 'invoice_id' => Invoice::query()->sole()->id]);

    $this->travelTo('2026-04-06 08:00:00');

    expect(app(Tick::class)()['reminded'])->toBe(0);
});

it('gives a late invoice at least a week to pay', function () {
    linesFor($this->organiser, '2026-03', 2);
    $this->travelTo('2026-04-09 08:00:00'); // the scheduler was down since the 1st

    app(Tick::class)();

    expect(Invoice::query()->sole()->due_at->utc()->format('Y-m-d H:i'))->toBe('2026-04-15 23:00'); // 16 April 00:00 Tunis
});
