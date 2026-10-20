<?php

namespace Modules\Reviews\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Reviews\Actions\SaveReview;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewPresenter;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Contracts\TripRequests;

final class MyReviewController
{
    public function __construct(private readonly SaveReview $save, private readonly ReviewPresenter $present) {}

    /** POST /trips/{id}/review: create or edit (the app sends only GET and POST). */
    public function store(Request $request, string $id): JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        $text = ['nullable', 'string', 'max:'.(int) config('reviews.text_max')];
        $data = $request->validate([
            'organiser' => ['nullable', 'array'],
            'organiser.stars' => ['required_with:organiser', 'integer', 'between:1,5'],
            'organiser.text' => $text,
            'place' => ['nullable', 'array'],
            'place.stars' => ['required_with:place', 'integer', 'between:1,5'],
            'place.text' => $text,
            'place.photos' => ['sometimes', 'array', 'max:'.(int) config('reviews.max_photos')],
            'place.photos.*' => ['string', 'distinct', Rule::exists('review_uploads', 'hash')->where('user_id', $userId)],
        ]);
        if (empty($data['organiser']) && empty($data['place'])) {
            throw new ApiException(ApiErrorCode::Validation, 'Rate the organiser or the place');
        }

        $review = ($this->save)($id, $userId, $data['organiser'] ?? null, isset($data['place']) ? [
            'stars' => $data['place']['stars'],
            'text' => $data['place']['text'] ?? null,
            'photos' => $data['place']['photos'] ?? [],
        ] : null);

        return new JsonResponse($this->present->mine($review, $this->endsAt($review)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $review = Review::query()->where('trip_id', strtolower($id))
            ->where('user_id', (string) $request->user()->getAuthIdentifier())->first();
        if ($review === null) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }

        return new JsonResponse($this->present->mine($review, $this->endsAt($review)));
    }

    private function endsAt(Review $review): string
    {
        return (string) app(TripRequests::class)->trip($review->trip_id)['endsAt'];
    }
}
