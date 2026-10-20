<?php

use Illuminate\Support\Facades\Storage;
use Modules\Identity\Models\User;
use Modules\Media\Testing\Images;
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
