<?php

namespace Modules\Reviews\Services;

use Modules\Media\Contracts\ReviewPhotos;
use Modules\Reviews\Actions\SaveReview;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Support\Iso;

final class ReviewPresenter
{
    public function __construct(private readonly ReviewPhotos $photos) {}

    /**
     * The camper's own view: the latest version and its state.
     *
     * @return array<string, mixed>
     */
    public function mine(Review $review, string $endsAt): array
    {
        /** @var ReviewVersion $latest */
        $latest = ReviewVersion::query()->findOrFail($review->latest_version_id);

        return [
            'tripId' => $review->trip_id,
            'bookingId' => $review->booking_id,
            'status' => $review->removed_at !== null ? 'removed' : $latest->status,
            'reason' => $review->removed_at === null && $latest->status === ReviewVersion::REJECTED ? $latest->reason : null,
            'organiser' => $latest->organiser_stars === null ? null : ['stars' => $latest->organiser_stars, 'text' => $latest->organiser_text],
            'place' => $latest->place_stars === null ? null : [
                'stars' => $latest->place_stars,
                'text' => $latest->place_text,
                'photos' => array_map(fn (string $hash) => $this->ownPhoto($hash, $latest->status === ReviewVersion::APPROVED), $latest->photos),
            ],
            'editableUntil' => Iso::format(SaveReview::closesAt($endsAt)),
        ];
    }

    /** @return array{hash: string, url480: string, url1280: string} */
    public function publicPhoto(string $hash): array
    {
        return ['hash' => $hash, 'url480' => $this->photos->url($hash, 480), 'url1280' => $this->photos->url($hash, 1280)];
    }

    /** @return array{hash: string, url480: string, url1280: string} */
    private function ownPhoto(string $hash, bool $published): array
    {
        return $published ? $this->publicPhoto($hash) : [
            'hash' => $hash,
            'url480' => url("/api/v1/reviews/photos/{$hash}/480"),
            'url1280' => url("/api/v1/reviews/photos/{$hash}/1280"),
        ];
    }
}
