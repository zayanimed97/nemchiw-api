<?php

use Modules\Identity\Contracts\Accounts;
use Modules\Media\Testing\Images;
use Modules\Reviews\Actions\DecideReview;
use Modules\Reviews\Actions\RemoveReview;
use Modules\Reviews\Models\Review;
use Modules\Spots\Factories\SpotFactory;
use Modules\Spots\Models\Spot;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
});

it("lists an organiser's approved reviews with words, newest first", function () {
    [$trip, $campers] = finishedTripWith($this, 3);
    $campers[0]->forceFill(['first_name' => 'Amira', 'last_name' => 'Secret'])->save();
    approvedReview($this, $campers[0], $trip, 5, 4, 'Knew every path');
    $this->travel(1)->minutes();
    approvedReview($this, $campers[1], $trip, 3, null);
    $this->travel(1)->minutes();
    approvedReview($this, $campers[2], $trip, 4, null, 'Late meetup');

    $response = $this->getJson("/api/v1/organisers/{$trip->organiser_id}/reviews")->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.text'))->toBe('Late meetup')
        ->and($response->json('data.1'))->toMatchArray([
            'stars' => 5, 'text' => 'Knew every path', 'firstName' => 'Amira', 'month' => '2026-10', 'photos' => [],
            'place' => ['kind' => 'spot', 'id' => 'ain-draham', 'name' => Spot::query()->find('ain-draham')->name],
        ])
        ->and($response->json('nextCursor'))->toBeNull();
    expect(json_encode($response->json()))->not->toContain('Secret');
});

it('never lists pending, rejected, removed or hidden reviews', function () {
    [$trip, $campers] = finishedTripWith($this, 4);
    saveReview($this, $campers[0], $trip, ['organiser' => ['stars' => 5, 'text' => 'Pending']])->assertOk();
    saveReview($this, $campers[1], $trip, ['organiser' => ['stars' => 1, 'text' => 'Rejected']])->assertOk();
    app(DecideReview::class)->reject(Review::query()->where('user_id', $campers[1]->id)->value('latest_version_id'), 'No', 'admin-1');
    app(RemoveReview::class)(approvedReview($this, $campers[2], $trip, 2, null, 'Removed'), 'admin-1');
    approvedReview($this, $campers[3], $trip, 4, null, 'Hidden');
    app(Accounts::class)->ban($campers[3]->id, 'Fake', 'admin-1');

    expect($this->getJson("/api/v1/organisers/{$trip->organiser_id}/reviews")->json('data'))->toBe([]);
});

it("lists a place's photos only from live reviews", function () {
    [$trip, $campers] = finishedTripWith($this, 2);
    $live = uploadReviewPhoto($this, $campers[0], $trip);
    $waiting = uploadReviewPhoto($this, $campers[1], $trip, Images::png());
    approvedReview($this, $campers[0], $trip, null, 5, 'Cork oaks', [$live]);
    saveReview($this, $campers[1], $trip, ['place' => ['stars' => 4, 'text' => null, 'photos' => [$waiting]]])->assertOk();

    $photos = $this->getJson('/api/v1/places/spot/ain-draham/photos')->assertOk()->json('data');
    expect($photos)->toHaveCount(1)
        ->and($photos[0]['hash'])->toBe($live)
        ->and($photos[0]['url480'])->toEndWith("/media/reviews/{$live}-480.webp")
        ->and($photos[0]['month'])->toBe('2026-10');

    $reviews = $this->getJson('/api/v1/places/spot/ain-draham/reviews')->json('data');
    expect($reviews)->toHaveCount(1)->and($reviews[0]['photos'][0]['hash'])->toBe($live);
});

it('pages with a cursor', function () {
    config(['reviews.page_size' => 2]);
    [$trip, $campers] = finishedTripWith($this, 3);
    foreach ($campers as $i => $camper) {
        approvedReview($this, $camper, $trip, 5, null, "Review {$i}");
        $this->travel(1)->minutes();
    }

    $first = $this->getJson("/api/v1/organisers/{$trip->organiser_id}/reviews")->json();
    $second = $this->getJson("/api/v1/organisers/{$trip->organiser_id}/reviews?cursor={$first['nextCursor']}")->json();

    expect(array_column($first['data'], 'text'))->toBe(['Review 2', 'Review 1'])
        ->and(array_column($second['data'], 'text'))->toBe(['Review 0'])
        ->and($second['nextCursor'])->toBeNull();
});

it('refuses an unknown place kind', function () {
    $this->getJson('/api/v1/places/castle/x/reviews')->assertNotFound();
});
