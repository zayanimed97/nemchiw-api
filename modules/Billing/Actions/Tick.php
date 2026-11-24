<?php

namespace Modules\Billing\Actions;

use Carbon\CarbonImmutable;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Services\CreditLedger;
use Modules\Shared\Events\CreditsExpiring;
use Modules\Shared\Support\Iso;

/** Hourly: expires lots past their date, and warns once 14 days before a lot with credits left expires. */
final class Tick
{
    public const WARN_DAYS = 14;

    public function __construct(private readonly CreditLedger $ledger) {}

    /** @return array{expired: int, warned: int} */
    public function __invoke(): array
    {
        $now = CarbonImmutable::now();

        return ['expired' => $this->ledger->expireDue($now), 'warned' => $this->warn($now)];
    }

    private function warn(CarbonImmutable $now): int
    {
        $lots = CreditEntry::query()->whereNotNull('remaining')->where('remaining', '>', 0)->whereNull('warned_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now->format('Y-m-d H:i:s.v'))
            ->where('expires_at', '<=', $now->addDays(self::WARN_DAYS)->format('Y-m-d H:i:s.v'))
            ->get();
        $warned = 0;
        foreach ($lots as $lot) {
            if (CreditEntry::query()->whereKey($lot->id)->whereNull('warned_at')->update(['warned_at' => $now->format('Y-m-d H:i:s.v')]) === 1) {
                event(new CreditsExpiring($lot->organiser_id, (int) $lot->remaining, Iso::format($lot->expires_at)));
                $warned++;
            }
        }

        return $warned;
    }
}
