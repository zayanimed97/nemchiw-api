<?php

namespace Modules\Reviews\Services;

use Modules\Reviews\Actions\RemoveReview;
use Modules\Reviews\Contracts\Moderation;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;

final class EloquentModeration implements Moderation
{
    public function __construct(private readonly RemoveReview $remove) {}

    public function authorOf(string $reviewId): ?string
    {
        return Review::query()->whereKey(strtolower($reviewId))->value('user_id');
    }

    public function hasPhoto(string $reviewId, string $hash): bool
    {
        $live = Review::query()->whereKey(strtolower($reviewId))->value('live_version_id');

        return $live !== null && in_array($hash, ReviewVersion::query()->find($live)?->photos ?? [], true);
    }

    public function remove(string $reviewId, string $adminId): void
    {
        ($this->remove)(strtolower($reviewId), $adminId);
    }

    public function removePhoto(string $reviewId, string $hash, string $adminId): void
    {
        $this->remove->photo(strtolower($reviewId), $hash, $adminId);
    }
}
