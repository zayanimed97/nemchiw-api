<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Admin\Filament\Pages\PaymentsQueue;
use Modules\Admin\Filament\Resources\BillingInvoices\Pages\ListBillingInvoices;
use Modules\Admin\Filament\Resources\BillingLines\Pages\ListBillingLines;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Media\Contracts\ReceiptPhotos;
use Modules\Media\Testing\Images;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-04-02 10:00:00');
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
    $this->momen = tripReady(['first_name' => 'Momen']);
});

function waitingPayment($test, string $month = '2026-03', int $total = 75000): Payment
{
    $payment = paymentFor($test->momen->id, [openInvoice($test->momen->id, $month, $total)]);
    $payment->forceFill(['receipt_hash' => app(ReceiptPhotos::class)->store(Images::jpeg())])->save();

    return $payment;
}

it('lists waiting receipts oldest first with the frozen amount', function () {
    $first = waitingPayment($this);
    $this->travel(1)->minutes();
    $rania = tripReady(['first_name' => 'Rania']);
    $second = paymentFor($rania->id, [openInvoice($rania->id, '2026-03', 22500)]);

    $pending = Livewire::test(PaymentsQueue::class)->instance()->getPending();

    expect(array_column($pending, 'id'))->toBe([$first->id, $second->id])
        ->and($pending[0])->toMatchArray(['organiser' => 'Momen', 'invoices' => ['2026-03'], 'amount' => '75 TND'])
        ->and($pending[1]['amount'])->toBe('22.5 TND');
});

it('accepts and logs', function () {
    $payment = waitingPayment($this);

    Livewire::test(PaymentsQueue::class)->callAction(TestAction::make('accept')->arguments(['payment' => $payment->id]));

    expect($payment->fresh()->status)->toBe('accepted')
        ->and(Invoice::query()->sole()->status)->toBe('paid')
        ->and(AdminAction::query()->where('action', 'payment.accept')->where('target_kind', 'payment')->where('target_id', $payment->id)->exists())->toBeTrue();
});

it('rejects with a required reason and logs', function () {
    $payment = waitingPayment($this);

    Livewire::test(PaymentsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['payment' => $payment->id]), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(PaymentsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['payment' => $payment->id]), data: ['reason' => 'The receipt shows 57 TND, not 75.']);

    expect($payment->fresh()->only(['status', 'reason']))->toBe(['status' => 'rejected', 'reason' => 'The receipt shows 57 TND, not 75.'])
        ->and(AdminAction::query()->where('action', 'payment.reject')->value('changes'))->toBe(['reason' => 'The receipt shows 57 TND, not 75.']);
});

it('serves a receipt to admins only', function () {
    $payment = waitingPayment($this);

    $this->get("/admin/receipts/{$payment->id}")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->app['auth']->forgetGuards();
    $this->get("/admin/receipts/{$payment->id}")->assertRedirect();
});

it('marks an invoice paid from the invoices list and logs', function () {
    $invoice = openInvoice($this->momen->id);

    Livewire::test(ListBillingInvoices::class)->callAction(TestAction::make('markPaid')->table($invoice));

    expect($invoice->fresh()->paid_by)->toBe('admin')
        ->and(AdminAction::query()->where('action', 'invoice.mark_paid')->where('target_id', $invoice->id)->exists())->toBeTrue();
});

it('voids a line with a reason and logs', function () {
    linesFor($this->momen->id, '2026-03', 2, 6000);
    $this->travelTo('2026-04-01 08:00:00');
    app(Tick::class)();
    $line = BillingLine::query()->first();

    Livewire::test(ListBillingLines::class)->callAction(TestAction::make('void')->table($line), data: ['reason' => 'Wrong person scanned']);

    expect($line->fresh()->voided_at)->not->toBeNull()
        ->and(Invoice::query()->sole()->total_millimes)->toBe(6000)
        ->and(AdminAction::query()->where('action', 'billing_line.void')->where('target_kind', 'billing_line')->value('changes'))->toBe(['reason' => 'Wrong person scanned']);
});
