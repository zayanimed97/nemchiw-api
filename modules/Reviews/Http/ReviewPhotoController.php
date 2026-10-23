<?php

namespace Modules\Reviews\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Media\Contracts\ReviewPhotos;
use Modules\Reviews\Actions\SaveReview;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReviewPhotoController
{
    public function __construct(private readonly ReviewPhotos $photos) {}

    /** POST /reviews/photos {tripId | bookingId, photo}: one photo for a review the person may write now. */
    public function store(Request $request, SaveReview $save): JsonResponse
    {
        $request->validate([
            'tripId' => ['required_without:bookingId', 'nullable', 'string', 'max:26'],
            'bookingId' => ['required_without:tripId', 'nullable', 'string', 'max:26'],
            'photo' => ['required', 'file', 'max:5120'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $request->filled('bookingId')
            ? $save->openStay(strtolower((string) $request->input('bookingId')), $userId)
            : $save->openTrip((string) $request->input('tripId'), $userId);

        $hash = $this->photos->store((string) file_get_contents($request->file('photo')->getRealPath()));
        DB::table('review_uploads')->insertOrIgnore(['hash' => $hash, 'user_id' => $userId, 'created_at' => now()]);

        return new JsonResponse(['hash' => $hash]);
    }

    /** GET /reviews/photos/{hash}/{size}: the author's own photo while it is not public. */
    public function show(Request $request, string $hash, int $size): BinaryFileResponse
    {
        $mine = DB::table('review_uploads')->where('hash', $hash)
            ->where('user_id', (string) $request->user()->getAuthIdentifier())->exists();
        $path = $mine ? $this->photos->privatePath($hash, $size) : null;
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }
}
