<?php

use Illuminate\Support\Facades\Storage;
use Modules\Media\Contracts\ReviewPhotos;
use Modules\Media\Testing\Images;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

beforeEach(function () {
    Storage::fake('review_photos_private');
    Storage::fake('review_photos');
});

it('keeps a new photo private', function () {
    $photos = app(ReviewPhotos::class);

    $hash = $photos->store(Images::jpegWithExif());

    expect($hash)->toMatch('/^[0-9a-f]{32}$/');
    foreach ([480, 1280] as $size) {
        $path = $photos->privatePath($hash, $size);
        expect($path)->not->toBeNull()
            ->and(substr(file_get_contents($path), 8, 4))->toBe('WEBP')
            ->and(file_get_contents($path))->not->toContain('GPSLatitude');
        Storage::disk('review_photos')->assertMissing("{$hash}-{$size}.webp");
    }
    expect($photos->privatePath($hash, 720))->toBeNull()
        ->and($photos->privatePath('../etc/passwd', 480))->toBeNull();
});

it('publishes and unpublishes both sizes', function () {
    $photos = app(ReviewPhotos::class);
    $hash = $photos->store(Images::jpegWithExif());

    $photos->publish($hash);
    Storage::disk('review_photos')->assertExists(["{$hash}-480.webp", "{$hash}-1280.webp"]);
    expect($photos->url($hash, 480))->toEndWith("/media/reviews/{$hash}-480.webp");

    $photos->unpublish($hash);
    Storage::disk('review_photos')->assertMissing(["{$hash}-480.webp", "{$hash}-1280.webp"]);
    expect($photos->privatePath($hash, 1280))->not->toBeNull();

    $photos->forget($hash);
    expect($photos->privatePath($hash, 1280))->toBeNull();
});

it('rejects a file that is not an image', function () {
    expect(fn () => app(ReviewPhotos::class)->store('not an image'))
        ->toThrow(fn (ApiException $e) => expect($e->error)->toBe(ApiErrorCode::Validation));
});
