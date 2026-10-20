<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Testing\Images;
use Modules\Reviews\Actions\DecideReview;
use Modules\Reviews\Actions\RemoveReview;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Events\ReviewDecided;
use Modules\Spots\Factories\SpotFactory;
use Modules\Spots\Models\Spot;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
});

it('publishes an approved review and counts it', function () {
    Event::fake([ReviewDecided::class]);
    [$trip, [$camper]] = finishedTripWith($this);
    $hash = uploadReviewPhoto($this, $camper, $trip);

    $id = approvedReview($this, $camper, $trip, 4, 5, 'Lovely', [$hash]);

    $review = Review::query()->find($id);
    expect($review->live_version_id)->toBe($review->latest_version_id)
        ->and($review->live->status)->toBe('approved')
        ->and($review->live->decided_by)->toBe('admin-1');
    Storage::disk('review_photos')->assertExists("{$hash}-480.webp");
    expect(ratingOf('organiser', $trip->organiser_id))->toMatchArray(['ratings' => 1, 'reviews' => 1])
        ->and(ratingOf('spot', 'ain-draham'))->toMatchArray(['ratings' => 1, 'reviews' => 1, 'went' => 1]);
    Event::assertDispatched(ReviewDecided::class, fn (ReviewDecided $e) => $e->reviewId === $id && $e->status === 'approved' && $e->userId === $camper->id && $e->tripId === $trip->id);
});

it('keeps the old live version when an edit is rejected', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $id = approvedReview($this, $camper, $trip, 5, null, 'Great');
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 1, 'text' => 'Rude words']])->assertOk();
    $review = Review::query()->find($id);
    $live = $review->live_version_id;

    app(DecideReview::class)->reject($review->fresh()->latest_version_id, 'Insults are not allowed', 'admin-1');

    expect($review->fresh()->live_version_id)->toBe($live)
        ->and($review->fresh()->latest->status)->toBe('rejected')
        ->and($review->fresh()->latest->reason)->toBe('Insults are not allowed');
    expect(ratingOf('organiser', $trip->organiser_id)['ratings'])->toBe(1);
    $this->withToken(tokenFor($camper))->getJson("/api/v1/trips/{$trip->id}/review")
        ->assertJsonPath('status', 'rejected')->assertJsonPath('reason', 'Insults are not allowed');
});

it('supersedes the old live version when an edit is approved', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $id = approvedReview($this, $camper, $trip, 5, null, 'Great');
    $first = Review::query()->find($id)->live_version_id;
    approvedReview($this, $camper, $trip, 3, null, 'Better on reflection');

    expect(ReviewVersion::query()->find($first)->status)->toBe('superseded');
    expect(ratingOf('organiser', $trip->organiser_id)['ratings'])->toBe(1);
});

it('removes a review and its photos from everything', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $hash = uploadReviewPhoto($this, $camper, $trip);
    $id = approvedReview($this, $camper, $trip, 4, 5, 'Fine', [$hash]);

    app(RemoveReview::class)($id, 'admin-1');

    expect(Review::query()->find($id)->removed_at)->not->toBeNull();
    Storage::disk('review_photos')->assertMissing("{$hash}-480.webp");
    expect(ratingOf('organiser', $trip->organiser_id))->toMatchArray(['ratings' => 0, 'reviews' => 0])
        ->and(ratingOf('spot', 'ain-draham'))->toMatchArray(['ratings' => 0, 'reviews' => 0]);
});

it('removes a single photo', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $a = uploadReviewPhoto($this, $camper, $trip);
    $b = uploadReviewPhoto($this, $camper, $trip, Images::png());
    $id = approvedReview($this, $camper, $trip, null, 5, null, [$a, $b]);

    app(RemoveReview::class)->photo($id, $a, 'admin-1');

    expect(Review::query()->find($id)->live->photos)->toBe([$b]);
    Storage::disk('review_photos')->assertMissing("{$a}-480.webp");
    Storage::disk('review_photos')->assertExists("{$b}-480.webp");
});

it('touches the place so feeds resend it', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $before = Spot::query()->find('ain-draham')->updated_at;
    $this->travel(5)->minutes();

    approvedReview($this, $camper, $trip, null, 4);

    expect(Spot::query()->find('ain-draham')->updated_at->gt($before))->toBeTrue();
});
