<?php

namespace Modules\Media\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Contracts\ReviewPhotos;
use Modules\Media\Images\Reencoder;

final class ReviewPhotoStore implements ReviewPhotos
{
    public function __construct(private readonly Reencoder $reencoder) {}

    public function store(string $bytes): string
    {
        $large = $this->reencoder->toWebp($bytes, 1280);
        $small = $this->reencoder->toWebp($bytes, 480);
        $hash = substr(hash('sha256', $large), 0, 32);
        $this->private()->put($this->file($hash, 1280), $large);
        $this->private()->put($this->file($hash, 480), $small);

        return $hash;
    }

    public function privatePath(string $hash, int $size): ?string
    {
        if (! $this->valid($hash, $size)) {
            return null;
        }
        $file = $this->file($hash, $size);

        return $this->private()->exists($file) ? $this->private()->path($file) : null;
    }

    public function publish(string $hash): void
    {
        foreach (self::SIZES as $size) {
            $file = $this->file($hash, $size);
            if ($this->valid($hash, $size) && $this->private()->exists($file)) {
                $this->public()->put($file, $this->private()->get($file));
            }
        }
    }

    public function unpublish(string $hash): void
    {
        foreach (self::SIZES as $size) {
            $this->public()->delete($this->file($hash, $size));
        }
    }

    public function forget(string $hash): void
    {
        $this->unpublish($hash);
        foreach (self::SIZES as $size) {
            $this->private()->delete($this->file($hash, $size));
        }
    }

    public function url(string $hash, int $size): string
    {
        return url("/media/reviews/{$hash}-{$size}.webp");
    }

    private function valid(string $hash, int $size): bool
    {
        return in_array($size, self::SIZES, true) && preg_match('/^[0-9a-f]{32}$/', $hash) === 1;
    }

    private function file(string $hash, int $size): string
    {
        return "{$hash}-{$size}.webp";
    }

    private function private(): Filesystem
    {
        return Storage::disk('review_photos_private');
    }

    private function public(): Filesystem
    {
        return Storage::disk('review_photos');
    }
}
