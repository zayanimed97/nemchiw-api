<?php

namespace Modules\Reviews\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Reviews\Actions\Recount;
use Modules\Reviews\Models\Review;
use Modules\Shared\Events\UserBanned;
use Modules\Shared\Events\UserUnbanned;

/** A banned author's reviews leave every list and average; an unban brings them back. */
final class HideOnBan
{
    public function __construct(private readonly Recount $recount) {}

    public function handle(UserBanned|UserUnbanned $event): void
    {
        DB::transaction(function () use ($event) {
            $reviews = Review::query()->where('user_id', $event->userId)->get();
            Review::query()->where('user_id', $event->userId)
                ->update(['hidden_at' => $event instanceof UserBanned ? now() : null]);
            foreach ($reviews->pluck('organiser_id')->unique() as $organiserId) {
                $this->recount->subject('organiser', $organiserId);
            }
            foreach ($reviews->pluck('trip_id')->filter()->unique() as $tripId) {
                $this->recount->seriesOfTrip($tripId);
            }
            foreach ($reviews->map(fn (Review $r) => [$r->place_kind, $r->place_id])->unique(fn ($p) => implode(':', $p)) as [$kind, $id]) {
                $this->recount->subject($kind, $id);
            }
        });
    }
}
