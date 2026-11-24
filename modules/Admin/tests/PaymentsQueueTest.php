<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Admin\Filament\Pages\PaymentsQueue;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\CreditLedger;
use Modules\Media\Contracts\ReceiptPhotos;
use Modules\Media\Testing\Images;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-04-02 10:00:00');
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
    $this->momen = tripReady(['first_name' => 'Momen']);
});

function waitingPayment(string $userId, int $credits = 8, int $price = 180000): Payment
{
    return Payment::query()->create([
        'organiser_id' => $userId, 'kind' => 'credits', 'credits' => $credits, 'price_millimes' => $price,
        'reference' => 'NMW-C-'.strtoupper(substr(md5($userId.$credits), 0, 6)),
        'receipt_hash' => app(ReceiptPhotos::class)->store(Images::jpeg()), 'status' => 'pending',
    ]);
}

it('lists waiting receipts oldest first with the frozen amount', function () {
    $first = waitingPayment($this->momen->id);
    $this->travel(1)->minutes();
    $rania = tripReady(['first_name' => 'Rania']);
    $second = waitingPayment($rania->id, 2, 50000);

    $pending = Livewire::test(PaymentsQueue::class)->instance()->getPending();

    expect(array_column($pending, 'id'))->toBe([$first->id, $second->id])
        ->and($pending[0])->toMatchArray(['payer' => 'Momen', 'buys' => '8 credits', 'amount' => '180 TND'])
        ->and($pending[1]['amount'])->toBe('50 TND');
});

it('accepts and logs', function () {
    $payment = waitingPayment($this->momen->id);

    Livewire::test(PaymentsQueue::class)->callAction(TestAction::make('accept')->arguments(['payment' => $payment->id]));

    expect($payment->fresh()->status)->toBe('accepted')
        ->and(app(CreditLedger::class)->balance($this->momen->id))->toBe(8)
        ->and(AdminAction::query()->where('action', 'payment.accept')->where('target_kind', 'payment')->where('target_id', $payment->id)->exists())->toBeTrue();
});

it('rejects with a required reason and logs', function () {
    $payment = waitingPayment($this->momen->id);

    Livewire::test(PaymentsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['payment' => $payment->id]), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(PaymentsQueue::class)
        ->callAction(TestAction::make('reject')->arguments(['payment' => $payment->id]), data: ['reason' => 'The receipt shows 57 TND, not 75.']);

    expect($payment->fresh()->only(['status', 'reason']))->toBe(['status' => 'rejected', 'reason' => 'The receipt shows 57 TND, not 75.'])
        ->and(AdminAction::query()->where('action', 'payment.reject')->value('changes'))->toBe(['reason' => 'The receipt shows 57 TND, not 75.']);
});

it('serves a receipt to admins only', function () {
    $payment = waitingPayment($this->momen->id);

    $this->get("/admin/receipts/{$payment->id}")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->app['auth']->forgetGuards();
    $this->get("/admin/receipts/{$payment->id}")->assertRedirect();
});
