<?php

namespace Modules\Reviews\Contracts;

/** What Reports may know about and do to reviews. */
interface Moderation
{
    /** The author of a review, or null when there is no such review. */
    public function authorOf(string $reviewId): ?string;

    /** Whether the photo is on the review's live version. */
    public function hasPhoto(string $reviewId, string $hash): bool;

    /** Removes the whole review (locked for good). */
    public function remove(string $reviewId, string $adminId): void;

    /** Takes one photo off the review. */
    public function removePhoto(string $reviewId, string $hash, string $adminId): void;
}
