<?php

namespace Modules\Billing\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Shared\Events\CentreSubscriptionChanged;

final class EloquentCentreSubscriptions implements CentreSubscriptions
{
    public const TZ = 'Africa/Tunis';

    public function isActive(string $centreId): bool
    {
        $until = $this->untilOf($centreId);

        return $until !== null && $until >= CarbonImmutable::now(self::TZ)->toDateString();
    }

    public function untilOf(string $centreId): ?string
    {
        $until = DB::table('centre_subscriptions')->where('centre_id', $centreId)->value('until');

        return $until === null ? null : substr((string) $until, 0, 10);
    }

    public function setUntil(string $centreId, ?string $until, string $adminId): void
    {
        DB::table('centre_subscriptions')->updateOrInsert(['centre_id' => $centreId], [
            'until' => $until, 'updated_at' => now()->format('Y-m-d H:i:s.v'), 'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
        event(new CentreSubscriptionChanged($centreId));
    }

    /** A renewal of `$months` accepted: from the later of today and the current end. Returns the new end. */
    public function extend(string $centreId, int $months): string
    {
        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $current = $this->untilOf($centreId);
        $from = $current !== null && $current >= $today->toDateString() ? CarbonImmutable::parse($current, self::TZ) : $today;
        $until = $from->addMonthsNoOverflow($months)->toDateString();
        DB::table('centre_subscriptions')->updateOrInsert(['centre_id' => $centreId], [
            'until' => $until, 'updated_at' => now()->format('Y-m-d H:i:s.v'), 'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
        event(new CentreSubscriptionChanged($centreId));

        return $until;
    }
}
