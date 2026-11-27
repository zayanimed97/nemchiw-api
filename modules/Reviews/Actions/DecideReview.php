<?php

namespace Modules\Reviews\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Media\Contracts\ReviewPhotos;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Events\ReviewDecided;
use Modules\Shared\Places\PlaceDirectory;

/** The admin's decision on a pending version (the trip reviews queue). */
final class DecideReview
{
    public function __construct(private readonly ReviewPhotos $photos, private readonly Recount $recount, private readonly PlaceDirectory $places) {}

    /** `$adminId` null = approved by itself (a stars-only review, lean plan L.3): no push, the app already shows it. */
    public function approve(string $versionId, ?string $adminId): void
    {
        DB::transaction(function () use ($versionId, $adminId) {
            [$review, $version] = $this->pending($versionId);
            $previous = $review->live_version_id === null ? null : ReviewVersion::query()->find($review->live_version_id);
            $previous?->forceFill(['status' => ReviewVersion::SUPERSEDED])->save();
            $version->forceFill(['status' => ReviewVersion::APPROVED, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            $review->forceFill(['live_version_id' => $version->id])->save();

            foreach ($version->photos as $hash) {
                $this->photos->publish($hash);
            }
            foreach (array_diff($previous?->photos ?? [], $version->photos) as $hash) {
                $this->photos->unpublish($hash);
            }
            $this->recount->review($review->organiser_id, $review->place_kind, $review->place_id, $review->trip_id);
            if ($adminId !== null) {
                event(new ReviewDecided($review->id, $review->user_id, $review->trip_id, 'approved', $this->placeName($review), $review->booking_id));
            }
        });
    }

    public function reject(string $versionId, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($versionId, $reason, $adminId) {
            [$review, $version] = $this->pending($versionId);
            $version->forceFill(['status' => ReviewVersion::REJECTED, 'reason' => $reason, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            event(new ReviewDecided($review->id, $review->user_id, $review->trip_id, 'rejected', $this->placeName($review), $review->booking_id));
        });
    }

    /** @return array<string, string> */
    private function placeName(Review $review): array
    {
        return $this->places->find($review->place_kind, $review->place_id)['name'] ?? [];
    }

    /** @return array{Review, ReviewVersion} */
    private function pending(string $versionId): array
    {
        $version = ReviewVersion::query()->lockForUpdate()->findOrFail($versionId);
        $review = Review::query()->lockForUpdate()->findOrFail($version->review_id);
        if ($version->status !== ReviewVersion::PENDING || $review->removed_at !== null) {
            throw new \InvalidArgumentException("Version {$versionId} is not waiting for a decision");
        }

        return [$review, $version];
    }
}
