<?php

namespace Modules\Admin\Http;

use Modules\Media\Contracts\ReviewPhotos;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** A camper's review photo (private until approved), for an admin judging it. */
final class ReviewPhotoController
{
    public function __invoke(string $hash, int $size, ReviewPhotos $photos): BinaryFileResponse
    {
        $path = $photos->privatePath($hash, $size);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
