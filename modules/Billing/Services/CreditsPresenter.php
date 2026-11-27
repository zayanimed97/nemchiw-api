<?php

namespace Modules\Billing\Services;

use Carbon\CarbonImmutable;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Models\CreditPack;
use Modules\Billing\Models\Payment;
use Modules\Billing\Support\Reference;
use Modules\Shared\Support\Iso;
use Modules\Trips\Contracts\TripRequests;

/** GET /me/credits: what the Organiser tab, the history and the buy screen show. */
final class CreditsPresenter
{
    public const ENTRIES = 50;

    /** The app mentions an expiry only this close. */
    public const EXPIRY_NOTICE_DAYS = 30;

    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly Settings $settings,
        private readonly TripRequests $trips,
    ) {}

    /** @return array<string, mixed> */
    public function state(string $userId): array
    {
        $now = CarbonImmutable::now();
        $entries = CreditEntry::query()->where('organiser_id', $userId)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::ENTRIES)->get();
        $prices = Payment::query()->whereKey($entries->pluck('payment_id')->filter()->all())->pluck('price_millimes', 'id');
        $trips = $this->trips->summaries($entries->pluck('trip_id')->filter()->unique()->values()->all());
        $soonest = CreditEntry::query()->where('organiser_id', $userId)->whereNotNull('remaining')->where('remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now->format('Y-m-d H:i:s.v'))
            ->where('expires_at', '<=', $now->addDays(self::EXPIRY_NOTICE_DAYS)->format('Y-m-d H:i:s.v'))
            ->orderBy('expires_at')->first();
        $latest = Payment::query()->where('organiser_id', $userId)->where('kind', Payment::CREDITS)
            ->orderByDesc('created_at')->orderByDesc('id')->first();
        $settings = $this->settings->get();

        return [
            'balance' => $this->ledger->balance($userId),
            'expiring' => $soonest === null ? null : ['credits' => (int) $soonest->remaining, 'expiresAt' => Iso::format($soonest->expires_at)],
            'pending' => $latest !== null && in_array($latest->status, [Payment::PENDING, Payment::REJECTED], true) ? [
                'id' => $latest->id, 'packId' => $latest->pack_id, 'credits' => (int) $latest->credits, 'priceMillimes' => $latest->price_millimes,
                'sentAt' => Iso::format($latest->created_at), 'status' => $latest->status, 'reason' => $latest->reason,
            ] : null,
            'entries' => $entries->map(fn (CreditEntry $e) => [
                'id' => $e->id,
                'kind' => $e->kind,
                'delta' => $e->delta,
                'createdAt' => Iso::format($e->created_at),
                'expiresAt' => $e->expires_at === null ? null : Iso::format($e->expires_at),
                'note' => $e->kind === 'expire' ? null : $e->note,
                'refundReason' => $e->refund_reason,
                'priceMillimes' => $e->payment_id === null ? null : ($prices[$e->payment_id] ?? null),
                'trip' => $e->trip_id === null ? null : ($trips[$e->trip_id] ?? null),
            ])->values()->all(),
            'packs' => CreditPack::query()->where('active', true)->orderBy('position')->orderBy('credits')->get()
                ->map(fn (CreditPack $p) => ['id' => $p->id, 'credits' => $p->credits, 'priceMillimes' => $p->price_millimes])->all(),
            'reference' => Reference::forUser($userId),
            'referralCredits' => $this->settings->referralCredits(),
            'account' => $settings['rib'] !== null && $settings['holderName'] !== null
                ? ['rib' => $settings['rib'], 'holderName' => $settings['holderName']] : null,
            'serverTime' => Iso::format($now),
        ];
    }
}
