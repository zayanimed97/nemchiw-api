<?php

namespace Modules\Billing\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\CreditGrants;
use Modules\Billing\Contracts\TripCredits;
use Modules\Billing\Models\CreditEntry;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

/**
 * An organiser's credits: lots (what was granted or bought, with what's left of each) and the
 * entries that move them. Every write locks the organiser's live lots first, so two spends at
 * the same moment can't use the same credits, and the balance never goes below zero.
 */
final class CreditLedger implements CreditGrants, TripCredits
{
    /** A refund to a lot that has expired since lands in a new lot lasting this long. */
    public const REFUND_LOT_DAYS = 30;

    public function __construct(private readonly TripCost $cost) {}

    public function quote(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        return $this->cost->quote($startsAt, $endsAt);
    }

    public function balance(string $organiserId): int
    {
        return (int) $this->liveLots($organiserId)->sum('remaining');
    }

    public function grant(string $organiserId, int $credits, string $kind, ?CarbonImmutable $expiresAt, ?string $note, ?string $adminId, ?string $paymentId): CreditEntry
    {
        return CreditEntry::query()->create([
            'organiser_id' => $organiserId, 'kind' => $kind, 'delta' => $credits, 'remaining' => $credits,
            'expires_at' => $expiresAt, 'note' => $note, 'admin_id' => $adminId, 'payment_id' => $paymentId,
        ]);
    }

    public function trial(string $organiserId, string $adminId): void
    {
        $this->grant($organiserId, (int) config('billing.trial_credits'), 'trial', null, null, $adminId, null);
    }

    public function spend(string $organiserId, string $tripId, int $credits, string $note): void
    {
        if ($credits <= 0) {
            return;
        }
        DB::transaction(fn () => $this->take($organiserId, $credits, ['kind' => 'spend', 'trip_id' => $tripId, 'note' => $note]));
    }

    public function settle(string $organiserId, string $tripId, int $newCredits, string $note): int
    {
        return DB::transaction(function () use ($organiserId, $tripId, $newCredits, $note) {
            $this->lockLots($organiserId);
            $change = $newCredits - $this->spentOn($tripId);
            if ($change > 0) {
                $this->take($organiserId, $change, ['kind' => 'spend', 'trip_id' => $tripId, 'note' => $note]);
            } elseif ($change < 0) {
                $this->giveBack($organiserId, $tripId, -$change, 'date_change');
            }

            return $change;
        });
    }

    public function refund(string $organiserId, string $tripId, string $reason): int
    {
        return DB::transaction(function () use ($organiserId, $tripId, $reason) {
            $this->lockLots($organiserId);
            $amount = $this->spentOn($tripId);
            if ($amount > 0) {
                $this->giveBack($organiserId, $tripId, $amount, $reason);
            }

            return $amount;
        });
    }

    public function spentOn(string $tripId): int
    {
        return -(int) CreditEntry::query()->where('trip_id', $tripId)->whereIn('kind', ['spend', 'refund'])->sum('delta');
    }

    /** The team's correction: positive adds a lot that never expires, negative takes like a spend. */
    public function adjust(string $organiserId, int $delta, string $note, string $adminId): void
    {
        if ($delta > 0) {
            $this->grant($organiserId, $delta, 'adjust', null, $note, $adminId, null);
        } elseif ($delta < 0) {
            DB::transaction(fn () => $this->take($organiserId, -$delta, ['kind' => 'adjust', 'note' => $note, 'admin_id' => $adminId]));
        }
    }

    /** Writes an `expire` entry for every lot past its date with credits left. Returns how many. */
    public function expireDue(CarbonImmutable $now): int
    {
        return DB::transaction(function () use ($now) {
            $lots = CreditEntry::query()->whereNotNull('remaining')->where('remaining', '>', 0)
                ->whereNotNull('expires_at')->where('expires_at', '<=', $now->format('Y-m-d H:i:s.v'))
                ->lockForUpdate()->get();
            foreach ($lots as $lot) {
                CreditEntry::query()->create([
                    'organiser_id' => $lot->organiser_id, 'kind' => 'expire', 'delta' => -$lot->remaining,
                    'note' => $lot->id,
                ]);
                $lot->forceFill(['remaining' => 0])->save();
            }

            return $lots->count();
        });
    }

    /** @param array<string, mixed> $entry the spend or adjust row's own columns */
    private function take(string $organiserId, int $credits, array $entry): void
    {
        $lots = $this->lockLots($organiserId);
        $balance = (int) $lots->sum('remaining');
        if ($balance < $credits) {
            throw new ApiException(ApiErrorCode::NotEnoughCredits, 'Not enough credits', details: ['needed' => $credits, 'balance' => $balance]);
        }
        $spend = CreditEntry::query()->create(array_merge($entry, ['organiser_id' => $organiserId, 'delta' => -$credits]));
        $left = $credits;
        foreach ($lots as $lot) {
            $n = min($left, (int) $lot->remaining);
            $lot->forceFill(['remaining' => $lot->remaining - $n])->save();
            DB::table('credit_takes')->insert(['spend_entry_id' => $spend->id, 'lot_entry_id' => $lot->id, 'credits' => $n, 'returned' => 0]);
            $left -= $n;
            if ($left === 0) {
                break;
            }
        }
    }

    /** Returns `$amount` of the trip's spends to the lots they came from, newest take first. */
    private function giveBack(string $organiserId, string $tripId, int $amount, string $reason): void
    {
        $takes = DB::table('credit_takes')
            ->whereIn('spend_entry_id', CreditEntry::query()->where('trip_id', $tripId)->where('kind', 'spend')->select('id'))
            ->whereColumn('returned', '<', 'credits')
            ->orderByDesc('id')
            ->get();
        $now = CarbonImmutable::now();
        $left = $amount;
        $toNewLot = 0;
        foreach ($takes as $take) {
            $n = min($left, $take->credits - $take->returned);
            $lot = CreditEntry::query()->lockForUpdate()->findOrFail($take->lot_entry_id);
            if ($lot->expires_at === null || $lot->expires_at->greaterThan($now)) {
                $lot->forceFill(['remaining' => $lot->remaining + $n])->save();
            } else {
                $toNewLot += $n;
            }
            DB::table('credit_takes')->where('id', $take->id)->update(['returned' => $take->returned + $n]);
            $left -= $n;
            if ($left === 0) {
                break;
            }
        }
        CreditEntry::query()->create([
            'organiser_id' => $organiserId, 'kind' => 'refund', 'delta' => $amount, 'trip_id' => $tripId,
            'refund_reason' => $reason,
            'remaining' => $toNewLot > 0 ? $toNewLot : null,
            'expires_at' => $toNewLot > 0 ? $now->addDays(self::REFUND_LOT_DAYS) : null,
        ]);
    }

    /** @return Collection<int, CreditEntry> live lots in spending order, locked */
    private function lockLots(string $organiserId): Collection
    {
        return $this->liveLots($organiserId)
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** @return Builder<CreditEntry> */
    private function liveLots(string $organiserId): Builder
    {
        return CreditEntry::query()
            ->where('organiser_id', $organiserId)
            ->whereNotNull('remaining')
            ->where('remaining', '>', 0)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', CarbonImmutable::now()->format('Y-m-d H:i:s.v')));
    }
}
