<?php

use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Modules\Media\Testing\Images;
use Modules\Reviews\Actions\DecideReview;
use Modules\Reviews\Contracts\Ratings;
use Modules\Reviews\Models\Review;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

/**
 * A trip that ended yesterday at 13:00 with `$members` scanned campers (one request each).
 *
 * @return array{0: Trip, 1: list<User>}
 */
function finishedTripWith($test, int $members = 1, array $trip = []): array
{
    $model = TripFactory::new()->create(array_merge([
        'status' => 'finished',
        'starts_at' => now()->subDays(2)->setTime(16, 0),
        'ends_at' => now()->subDay()->setTime(13, 0),
    ], $trip));
    $people = [];
    for ($i = 0; $i < $members; $i++) {
        $people[] = User::query()->findOrFail(TripRequestFactory::new()->forTrip($model)->joined()->create()->leader_id);
    }

    return [$model, $people];
}

function fakeReviewDisks(): void
{
    Storage::fake('review_photos_private');
    Storage::fake('review_photos');
}

/** Uploads one photo as the person; returns its hash. */
function uploadReviewPhoto($test, User $user, Trip $trip, ?string $bytes = null): string
{
    return $test->withToken(tokenFor($user))
        ->post('/api/v1/reviews/photos', ['tripId' => $trip->id, 'photo' => Images::upload($bytes ?? Images::jpeg())], ['Accept' => 'application/json'])
        ->assertOk()->json('hash');
}

function saveReview($test, User $user, Trip $trip, array $body)
{
    return $test->withToken(tokenFor($user))->postJson("/api/v1/trips/{$trip->id}/review", $body);
}

/** Saves and approves a review; returns its id. */
function approvedReview($test, User $user, Trip $trip, ?int $organiserStars, ?int $placeStars, ?string $text = null, array $photos = []): string
{
    saveReview($test, $user, $trip, [
        'organiser' => $organiserStars === null ? null : ['stars' => $organiserStars, 'text' => $text],
        'place' => $placeStars === null ? null : ['stars' => $placeStars, 'text' => $text, 'photos' => $photos],
    ])->assertOk();
    $review = Review::query()->where('trip_id', $trip->id)->where('user_id', $user->id)->sole();
    // Stars-only reviews approve themselves (lean plan L.3).
    if ($review->fresh()->live_version_id !== $review->latest_version_id) {
        app(DecideReview::class)->approve($review->latest_version_id, 'admin-1');
    }

    return $review->id;
}

function ratingOf(string $type, string $id): array
{
    return app(Ratings::class)->for($type, [$id])[$id];
}
