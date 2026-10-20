<?php

namespace Modules\Reviews\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Contracts\TripRequests;

/**
 * A camper writes or edits their review of a trip. Every save is a new pending version; an
 * older pending one is superseded, and the approved (live) version stays public until the
 * new one is decided.
 */
final class SaveReview
{
    public function __construct(private readonly TripRequests $trips) {}

    /**
     * The trip as the camper may review it now, or review_closed.
     *
     * @return array{tripId: string, organiserId: string, placeKind: string, placeId: string, placeName: array<string, string>, endsAt: string}
     */
    public function openTrip(string $tripId, string $userId): array
    {
        $trip = $this->trips->reviewable($tripId, $userId);
        if ($trip === null || CarbonImmutable::now()->gt(self::closesAt($trip['endsAt']))) {
            throw new ApiException(ApiErrorCode::ReviewClosed, 'This trip can no longer be reviewed');
        }

        return $trip;
    }

    public static function closesAt(string $endsAt): CarbonImmutable
    {
        return CarbonImmutable::parse($endsAt)->addDays((int) config('reviews.window_days'));
    }

    /**
     * @param  array{stars: int, text: ?string}|null  $organiser
     * @param  array{stars: int, text: ?string, photos: list<string>}|null  $place
     */
    public function __invoke(string $tripId, string $userId, ?array $organiser, ?array $place): Review
    {
        $trip = $this->openTrip($tripId, $userId);

        return DB::transaction(function () use ($trip, $userId, $organiser, $place) {
            $review = Review::query()->where('trip_id', $trip['tripId'])->where('user_id', $userId)->lockForUpdate()->first();
            if ($review?->removed_at !== null) {
                throw new ApiException(ApiErrorCode::ReviewRemoved, 'This review was removed');
            }
            $review ??= Review::query()->create([
                'trip_id' => $trip['tripId'],
                'user_id' => $userId,
                'organiser_id' => $trip['organiserId'],
                'place_kind' => $trip['placeKind'],
                'place_id' => $trip['placeId'],
            ]);
            ReviewVersion::query()->where('review_id', $review->id)->where('status', ReviewVersion::PENDING)
                ->update(['status' => ReviewVersion::SUPERSEDED]);
            $version = ReviewVersion::query()->create([
                'review_id' => $review->id,
                'organiser_stars' => $organiser['stars'] ?? null,
                'organiser_text' => self::text($organiser['text'] ?? null),
                'place_stars' => $place['stars'] ?? null,
                'place_text' => self::text($place['text'] ?? null),
                'photos' => array_values($place['photos'] ?? []),
                'status' => ReviewVersion::PENDING,
            ]);
            $review->forceFill(['latest_version_id' => $version->id])->save();

            return $review;
        });
    }

    private static function text(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);

        return $text === '' ? null : $text;
    }
}
