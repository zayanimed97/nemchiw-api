<?php

namespace Modules\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Payment;
use Modules\Billing\Services\CreditLedger;
use Modules\Billing\Services\EloquentCentreSubscriptions;
use Modules\Billing\Services\Settings;
use Modules\Identity\Contracts\People;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Events\PaymentDecided;

/** The team's decision on a waiting receipt (the Payments queue). Credits arrive only here. */
final class DecidePayment
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly EloquentCentreSubscriptions $subscriptions,
        private readonly OrganiserRecords $organisers,
        private readonly People $people,
        private readonly Settings $settings,
    ) {}

    public function accept(string $paymentId, string $adminId): void
    {
        DB::transaction(function () use ($paymentId, $adminId) {
            $payment = $this->pending($paymentId);
            $payment->forceFill(['status' => Payment::ACCEPTED, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            if ($payment->kind === Payment::CREDITS) {
                $credits = (int) $payment->credits;
                $this->ledger->grant($payment->organiser_id, $credits, 'purchase',
                    CarbonImmutable::now()->addMonths((int) config('billing.purchase_months')), null, $adminId, $payment->id);
                $this->payReferrer($payment->organiser_id, $adminId);
                event(new PaymentDecided($payment->organiser_id, $payment->id, 'accepted', Payment::CREDITS,
                    credits: $credits, balance: $this->ledger->balance($payment->organiser_id)));
            } else {
                $until = $this->subscriptions->extend((string) $payment->centre_id, (int) $payment->months);
                event(new PaymentDecided($payment->organiser_id, $payment->id, 'accepted', Payment::SUBSCRIPTION, until: $until));
            }
        });
    }

    /** The organiser who sent this one gets their credits on this one's first accepted pack, once, while certified. */
    private function payReferrer(string $organiserId, string $adminId): void
    {
        $first = Payment::query()->where('organiser_id', $organiserId)->where('kind', Payment::CREDITS)
            ->where('status', Payment::ACCEPTED)->count() === 1;
        // The claim is the once-only guard (two packs accepted at the same moment); the count keeps it to the first pack.
        $referrer = $first ? $this->organisers->claimReferral($organiserId) : null;
        $credits = $this->settings->referralCredits();
        if ($referrer === null || $credits === 0 || ! $this->organisers->isCertified($referrer)) {
            return;
        }
        $name = (string) ($this->people->publicProfiles([$organiserId])[$organiserId]['firstName'] ?? '');
        $this->ledger->grant($referrer, $credits, 'referral', null, $name, $adminId, null);
    }

    public function reject(string $paymentId, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($paymentId, $reason, $adminId) {
            $payment = $this->pending($paymentId);
            $payment->forceFill(['status' => Payment::REJECTED, 'reason' => $reason, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            event(new PaymentDecided($payment->organiser_id, $payment->id, 'rejected', $payment->kind, credits: $payment->credits));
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
