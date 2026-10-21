<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Shared\Events\PaymentDecided;

/** The admin's decision on a waiting receipt (the payments queue). */
final class DecidePayment
{
    public function accept(string $paymentId, string $adminId): void
    {
        DB::transaction(function () use ($paymentId, $adminId) {
            $payment = $this->pending($paymentId);
            $payment->forceFill(['status' => Payment::ACCEPTED, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            $invoices = $payment->invoices()->lockForUpdate()->get();
            Invoice::query()->whereKey($invoices->modelKeys())->where('status', Invoice::OPEN)
                ->update(['status' => Invoice::PAID, 'paid_at' => now(), 'paid_by' => 'payment']);
            event(new PaymentDecided($payment->organiser_id, $payment->id, 'accepted', $invoices->pluck('month')->sort()->values()->all()));
        });
    }

    public function reject(string $paymentId, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($paymentId, $reason, $adminId) {
            $payment = $this->pending($paymentId);
            $payment->forceFill(['status' => Payment::REJECTED, 'reason' => $reason, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            event(new PaymentDecided($payment->organiser_id, $payment->id, 'rejected', $payment->invoices()->pluck('month')->sort()->values()->all()));
        });
    }

    private function pending(string $paymentId): Payment
    {
        $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);
        if ($payment->status !== Payment::PENDING) {
            throw new \InvalidArgumentException("Payment {$paymentId} is not waiting for a decision");
        }

        return $payment;
    }
}
