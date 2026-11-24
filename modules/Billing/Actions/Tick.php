<?php

namespace Modules\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\CreditEntry;
use Modules\Billing\Services\CreditLedger;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Shared\Events\CentreSubscriptionChanged;
use Modules\Shared\Events\CreditsExpiring;
use Modules\Shared\Events\SubscriptionEnding;
use Modules\Shared\Support\Iso;

/**
 * Hourly: expires lots past their date, warns once 14 days before a lot with credits left expires,
 * and tells a centre's manager 7 days and 1 day before the subscription ends.
 */
final class Tick
{
    public const WARN_DAYS = 14;

    public function __construct(private readonly CreditLedger $ledger, private readonly CentreManagers $managers) {}

    /** @return array{expired: int, warned: int, reminded: int} */
    public function __invoke(): array
    {
        $now = CarbonImmutable::now();

        return ['expired' => $this->ledger->expireDue($now), 'warned' => $this->warn($now), 'reminded' => $this->remindCentres($now), 'lapsed' => $this->lapse($now)];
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

    private function remindCentres(CarbonImmutable $now): int
    {
        $today = $now->setTimezone('Africa/Tunis')->startOfDay();
        $sent = 0;
        foreach ([7, 1] as $days) {
            $column = "reminded_{$days}_for";
            $until = $today->addDays($days)->toDateString();
            $rows = DB::table('centre_subscriptions')->where('until', $until)
                ->where(fn ($q) => $q->whereNull($column)->orWhere($column, '!=', $until))->get();
            foreach ($rows as $row) {
                $claimed = DB::table('centre_subscriptions')->where('centre_id', $row->centre_id)
                    ->where(fn ($q) => $q->whereNull($column)->orWhere($column, '!=', $until))->update([$column => $until]);
                $manager = $this->managers->ownerOf($row->centre_id);
                if ($claimed === 1 && $manager !== null) {
                    event(new SubscriptionEnding($manager, $row->centre_id, $until, $days));
                    $sent++;
                }
            }
        }

        return $sent;
    }

    /** The day after a subscription's last covered day: once, so the feed resends the centre as not bookable. */
    private function lapse(CarbonImmutable $now): int
    {
        $today = $now->setTimezone('Africa/Tunis')->toDateString();
        $rows = DB::table('centre_subscriptions')->whereNotNull('until')->where('until', '<', $today)
            ->where(fn ($q) => $q->whereNull('lapsed_for')->orWhereColumn('lapsed_for', '!=', 'until'))->get();
        foreach ($rows as $row) {
            DB::table('centre_subscriptions')->where('centre_id', $row->centre_id)->update(['lapsed_for' => $row->until]);
            event(new CentreSubscriptionChanged($row->centre_id));
        }

        return $rows->count();
    }
}
