<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Models\CreditPack;
use Modules\Billing\Models\Payment;
use Modules\Billing\Support\Reference;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Media\Contracts\ReceiptPhotos;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

/**
 * A receipt for something chosen first. What it buys and the price are frozen now, so a later
 * price change in the admin never touches it. A receipt of the same kind still waiting is replaced.
 */
final class SendPayment
{
    public function __construct(
        private readonly ReceiptPhotos $receipts,
        private readonly OrganiserRecords $organisers,
        private readonly CentreManagers $managers,
    ) {}

    public function buyCredits(string $userId, string $packId, string $receiptBytes): Payment
    {
        if (! $this->organisers->isCertified($userId)) {
            throw new ApiException(ApiErrorCode::NotCertified, 'Only certified organisers buy credits');
        }
        $pack = CreditPack::query()->whereKey($packId)->where('active', true)->first();
        if ($pack === null) {
            throw ValidationException::withMessages(['packId' => 'Choose a pack']);
        }

        return $this->store($userId, $receiptBytes, [
            'kind' => Payment::CREDITS, 'pack_id' => $pack->id, 'credits' => $pack->credits,
            'price_millimes' => $pack->price_millimes, 'reference' => Reference::forUser($userId),
        ]);
    }

    public function renew(string $userId, int $months, string $receiptBytes): Payment
    {
        $centreId = $this->managers->centreOf($userId);
        if ($centreId === null) {
            throw new ApiException(ApiErrorCode::NotCentreManager, 'Only a centre manager renews');
        }
        $price = DB::table('subscription_options')->where('months', $months)->value('price_millimes');
        if ($price === null) {
            throw ValidationException::withMessages(['months' => 'Choose 1, 3 or 12 months']);
        }

        return $this->store($userId, $receiptBytes, [
            'kind' => Payment::SUBSCRIPTION, 'months' => $months, 'centre_id' => $centreId,
            'price_millimes' => (int) $price, 'reference' => Reference::forUser($userId),
        ]);
    }

    /** @param array<string, mixed> $what */
    public function store(string $userId, string $receiptBytes, array $what): Payment
    {
        $hash = $this->receipts->store($receiptBytes);

        return DB::transaction(function () use ($userId, $hash, $what) {
            $waiting = Payment::query()->where('organiser_id', $userId)->where('kind', $what['kind'])
                ->where('status', Payment::PENDING)->lockForUpdate()->get();
            // Each purchase is its own bank transfer: only a new photo of the same one may replace it.
            $same = $what['kind'] === Payment::CREDITS ? 'pack_id' : 'months';
            if ($waiting->contains(fn (Payment $p) => $p->{$same} != $what[$same])) {
                throw new ApiException(ApiErrorCode::PaymentWaiting, 'A payment is already waiting for the team');
            }
            Payment::query()->whereKey($waiting->modelKeys())->update(['status' => Payment::REPLACED]);

            return Payment::query()->create(array_merge($what, [
                'organiser_id' => $userId, 'receipt_hash' => $hash, 'status' => Payment::PENDING,
            ]));
        });
    }
}
