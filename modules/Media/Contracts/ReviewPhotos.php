<?php

namespace Modules\Media\Contracts;

/**
 * Campers' photos of a place, attached to a review. Private until an admin approves the
 * review, then copied to the public web. The caller decides who may read the private copy.
 */
interface ReviewPhotos
{
    public const SIZES = [480, 1280];

    /** Re-encodes (EXIF and GPS dropped), stores both sizes privately, returns the hash. */
    public function store(string $bytes): string;

    /** Absolute path of a stored private size, or null. */
    public function privatePath(string $hash, int $size): ?string;

    /** Copies both sizes to the public web. */
    public function publish(string $hash): void;

    /** Takes both sizes off the public web; the private copy stays. */
    public function unpublish(string $hash): void;

    /** Deletes every copy. */
    public function forget(string $hash): void;

    /** @param 480|1280 $size */
    public function url(string $hash, int $size): string;
}
