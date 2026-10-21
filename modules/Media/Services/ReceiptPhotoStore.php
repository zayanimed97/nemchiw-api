<?php

namespace Modules\Media\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Contracts\ReceiptPhotos;
use Modules\Media\Images\Reencoder;

final class ReceiptPhotoStore implements ReceiptPhotos
{
    public function __construct(private readonly Reencoder $reencoder) {}

    public function store(string $bytes): string
    {
        $webp = $this->reencoder->toWebp($bytes, 2048);
        $hash = substr(hash('sha256', $webp), 0, 32);
        $this->disk()->put($this->file($hash), $webp);

        return $hash;
    }

    public function path(string $hash): ?string
    {
        if (! preg_match('/^[0-9a-f]{32}$/', $hash)) {
            return null;
        }
        $file = $this->file($hash);

        return $this->disk()->exists($file) ? $this->disk()->path($file) : null;
    }

    public function forget(string $hash): void
    {
        $this->disk()->delete($this->file($hash));
    }

    private function file(string $hash): string
    {
        return "receipts/{$hash}.webp";
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('media.receipts_disk'));
    }
}
