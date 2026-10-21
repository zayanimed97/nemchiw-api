<?php

namespace Modules\Media\Contracts;

/**
 * Payment receipts: one re-encoded WebP (2048 long side, readable text), never on the public
 * web. The caller decides who may read them; this only stores and finds files.
 */
interface ReceiptPhotos
{
    /** Re-encodes (EXIF and GPS dropped) and stores; returns the hash. */
    public function store(string $bytes): string;

    /** Absolute path of a stored receipt, or null. */
    public function path(string $hash): ?string;

    public function forget(string $hash): void;
}
