<?php

namespace Modules\Reviews\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Media\Contracts\ReviewPhotos;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;

/** After a report: a whole review (locked for good) or one of its photos leaves the public. */
final class RemoveReview
{
    public function __construct(private readonly ReviewPhotos $photos, private readonly Recount $recount) {}

    public function __invoke(string $reviewId, string $adminId): void
    {
        DB::transaction(function () use ($reviewId) {
            $review = Review::query()->lockForUpdate()->findOrFail($reviewId);
            $review->forceFill(['removed_at' => now()])->save();
            ReviewVersion::query()->where('review_id', $review->id)->where('status', ReviewVersion::PENDING)
                ->update(['status' => ReviewVersion::SUPERSEDED]);
            foreach (ReviewVersion::query()->find($review->live_version_id)?->photos ?? [] as $hash) {
                $this->photos->unpublish($hash);
            }
            $this->recount->review($review->organiser_id, $review->place_kind, $review->place_id, $review->trip_id);
        });
    }

    public function photo(string $reviewId, string $hash, string $adminId): void
    {
        DB::transaction(function () use ($reviewId, $hash) {
            $review = Review::query()->lockForUpdate()->findOrFail($reviewId);
            $live = ReviewVersion::query()->find($review->live_version_id);
            if ($live !== null) {
                $live->forceFill(['photos' => array_values(array_diff($live->photos, [$hash]))])->save();
            }
            $this->photos->unpublish($hash);
        });
    }
}
