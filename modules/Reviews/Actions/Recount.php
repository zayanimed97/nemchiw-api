<?php

namespace Modules\Reviews\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\Stays;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Contracts\TripRequests;

/**
 * Recomputes a subject's rating from the live versions of reviews that are neither removed nor
 * hidden (banned author). A full recount rather than increments: decisions are rare, and it
 * stays right through bans, unbans, edits and removals. A place is touched so feeds resend it.
 */
final class Recount
{
    public function __construct(private readonly TripRequests $trips, private readonly PlaceDirectory $places, private readonly Stays $stays) {}

    public function subject(string $type, string $id): void
    {
        $series = $type === 'series';
        $organiser = $type === 'organiser' || $series; // a series counts its organiser stars
        [$stars, $text] = $organiser ? ['organiser_stars', 'organiser_text'] : ['place_stars', 'place_text'];
        $live = DB::table('reviews')
            ->join('review_versions', 'review_versions.id', '=', 'reviews.live_version_id')
            ->whereNull('reviews.removed_at')->whereNull('reviews.hidden_at')
            ->whereNotNull("review_versions.{$stars}")
            ->when($series,
                fn ($q) => $q->whereIn('reviews.trip_id', $this->trips->tripIdsOfSeries($id)),
                fn ($q) => $q->when($organiser,
                    fn ($q) => $q->where('reviews.organiser_id', $id),
                    fn ($q) => $q->where('reviews.place_kind', $type)->where('reviews.place_id', $id)));

        DB::table('ratings')->upsert([[
            'subject_type' => $type,
            'subject_id' => $id,
            'stars_sum' => (int) (clone $live)->sum("review_versions.{$stars}"),
            'stars_count' => (clone $live)->count(),
            'reviews_listed' => (clone $live)->whereNotNull("review_versions.{$text}")->count(),
            'went' => $organiser ? 0 : $this->trips->wentTo($type, $id) + ($type === 'centre' ? $this->stays->wentTo($id) : 0),
            'updated_at' => now(),
        ]], ['subject_type', 'subject_id'], ['stars_sum', 'stars_count', 'reviews_listed', 'went', 'updated_at']);

        if (! $organiser) {
            $this->places->touch($type, $id);
        }
    }

    /** Every subject of a review: the organiser, the place, and the series of its trip. */
    public function review(?string $organiserId, string $placeKind, string $placeId, ?string $tripId = null): void
    {
        if ($organiserId !== null) {
            $this->subject('organiser', $organiserId);
        }
        $this->subject($placeKind, $placeId);
        $this->seriesOfTrip($tripId);
    }

    public function seriesOfTrip(?string $tripId): void
    {
        $series = $tripId === null ? null : $this->trips->seriesOf($tripId);
        if ($series !== null) {
            $this->subject('series', $series);
        }
    }
}
