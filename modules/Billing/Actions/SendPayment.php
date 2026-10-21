<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Media\Contracts\ReceiptPhotos;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

/**
 * The organiser sends a receipt: it covers every open invoice at this moment, and the amount
 * they were shown is frozen for the admin to compare. A receipt still waiting is replaced.
 */
final class SendPayment
{
    public function __construct(private readonly ReceiptPhotos $receipts) {}

    public function __invoke(string $organiserId, string $receiptBytes): Payment
    {
        if (! Invoice::query()->where('organiser_id', $organiserId)->where('status', Invoice::OPEN)->exists()) {
            throw new ApiException(ApiErrorCode::NothingOwed, 'Nothing to pay');
        }
        $hash = $this->receipts->store($receiptBytes);

        return DB::transaction(function () use ($organiserId, $hash) {
            $open = Invoice::query()->where('organiser_id', $organiserId)->where('status', Invoice::OPEN)->lockForUpdate()->get();
            if ($open->isEmpty()) {
                throw new ApiException(ApiErrorCode::NothingOwed, 'Nothing to pay');
            }
            Payment::query()->where('organiser_id', $organiserId)->where('status', Payment::PENDING)->update(['status' => Payment::REPLACED]);
            $payment = Payment::query()->create([
                'organiser_id' => $organiserId,
                'amount_millimes' => (int) $open->sum('total_millimes'),
                'receipt_hash' => $hash,
                'status' => Payment::PENDING,
            ]);
            $payment->invoices()->attach($open->modelKeys());

            return $payment;
        });
    }
}
