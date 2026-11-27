<?php

use Modules\Identity\Models\User;
use Modules\Media\Testing\Images;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
});

it('saves a review with both parts and photos', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    $a = uploadReviewPhoto($this, $camper, $trip);

    saveReview($this, $camper, $trip, [
        'organiser' => ['stars' => 4, 'text' => 'Knew every path.'],
        'place' => ['stars' => 5, 'text' => 'Cork oaks all around.', 'photos' => [$a]],
    ])->assertOk()
        ->assertJsonPath('tripId', $trip->id)
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('reason', null)
        ->assertJsonPath('organiser', ['stars' => 4, 'text' => 'Knew every path.'])
        ->assertJsonPath('place.stars', 5)
        ->assertJsonPath('place.photos.0.hash', $a)
        ->assertJsonPath('editableUntil', '2026-10-16T13:00:00.000Z');

    $review = Review::query()->sole();
    expect($review->organiser_id)->toBe($trip->organiser_id)
        ->and($review->place_kind)->toBe('spot')->and($review->place_id)->toBe('ain-draham')
        ->and($review->live_version_id)->toBeNull();
    $this->withToken(tokenFor($camper))->getJson("/api/v1/trips/{$trip->id}/review")->assertOk()->assertJsonPath('status', 'pending');
});

it('saves a review with only the organiser part', function () {
    [$trip, [$camper]] = finishedTripWith($this);

    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 3, 'text' => null], 'place' => null])
        ->assertOk()->assertJsonPath('place', null)->assertJsonPath('organiser.stars', 3);
});

it('refuses an empty review', function () {
    [$trip, [$camper]] = finishedTripWith($this);

    saveReview($this, $camper, $trip, ['organiser' => null, 'place' => null])->assertStatus(422)->assertJsonPath('code', 'validation');
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 6, 'text' => null]])->assertStatus(422);
    expect(Review::query()->count())->toBe(0);
});

it('refuses someone who was not scanned', function () {
    [$trip] = finishedTripWith($this);
    $accepted = TripRequestFactory::new()->forTrip($trip)->accepted()->create();

    saveReview($this, User::find($accepted->leader_id), $trip, ['organiser' => ['stars' => 5, 'text' => null]])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
    saveReview($this, User::find($trip->organiser_id), $trip, ['organiser' => ['stars' => 5, 'text' => null]])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('closes 7 days after the trip', function () {
    [$trip, [$camper]] = finishedTripWith($this);

    $this->travelTo('2026-10-16 13:00:00');
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 5, 'text' => null]])->assertOk();
    $this->travelTo('2026-10-16 13:01:00');
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 4, 'text' => null]])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('keeps the approved version public while an edit waits', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 5, 'text' => 'Great']])->assertOk();
    $review = Review::query()->sole();
    $first = ReviewVersion::query()->sole();
    $first->forceFill(['status' => 'approved'])->save();
    $review->forceFill(['live_version_id' => $first->id])->save();

    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 2, 'text' => 'Changed my mind']])
        ->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('organiser.stars', 2);

    expect($review->fresh()->live_version_id)->toBe($first->id)
        ->and($first->fresh()->status)->toBe('approved')
        ->and(ReviewVersion::query()->count())->toBe(2);
});

it('replaces a pending version with a newer edit', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 5, 'text' => 'Good']])->assertOk();
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 4, 'text' => 'Good, a bit late']])->assertOk();

    expect(ReviewVersion::query()->where('status', 'pending')->count())->toBe(1)
        ->and(ReviewVersion::query()->where('status', 'superseded')->count())->toBe(1)
        ->and(Review::query()->sole()->latest_version_id)->toBe(ReviewVersion::query()->where('status', 'pending')->value('id'));
});

it('refuses an edit of a removed review', function () {
    [$trip, [$camper]] = finishedTripWith($this);
    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 5, 'text' => null]])->assertOk();
    Review::query()->sole()->forceFill(['removed_at' => now()])->save();

    saveReview($this, $camper, $trip, ['organiser' => ['stars' => 4, 'text' => null]])
        ->assertStatus(409)->assertJsonPath('code', 'review_removed');
    $this->withToken(tokenFor($camper))->getJson("/api/v1/trips/{$trip->id}/review")->assertOk()->assertJsonPath('status', 'removed');
});

it("refuses more than 6 photos and someone else's photo", function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $mine = uploadReviewPhoto($this, $camper, $trip);
    $theirs = uploadReviewPhoto($this, $other, $trip, Images::png());
    expect($theirs)->not->toBe($mine);

    saveReview($this, $camper, $trip, ['place' => ['stars' => 5, 'text' => null, 'photos' => array_fill(0, 7, $mine)]])->assertStatus(422);
    saveReview($this, $camper, $trip, ['place' => ['stars' => 5, 'text' => null, 'photos' => [$theirs]]])->assertStatus(422);
    expect(Review::query()->count())->toBe(0);
});

it('lets every scanned party member review, not one removed before the scan', function () {
    [$leader, $party, $members, $trip] = readyPartyOf($this);
    askAsParty($this, $leader, $party, $trip)->assertCreated();
    $request = TripRequest::query()->sole();
    acceptAsOrganiser($this, $request);
    partyAs($this, $members[2])->postJson("/api/v1/parties/{$party->id}/leave")->assertOk();
    scan($this, $request, codeFor($request))->assertOk();
    $trip->forceFill(['status' => 'finished', 'ends_at' => now()->subHour()])->save();

    foreach ([$leader, $members[0], $members[1]] as $person) {
        saveReview($this, $person, $trip, ['organiser' => ['stars' => 5, 'text' => null]])->assertOk();
    }
    saveReview($this, $members[2], $trip, ['organiser' => ['stars' => 5, 'text' => null]])->assertStatus(422);
});

it('refuses an upload from someone with no open review', function () {
    [$trip] = finishedTripWith($this);
    $nobody = tripReady();

    $this->withToken(tokenFor($nobody))
        ->post('/api/v1/reviews/photos', ['tripId' => $trip->id, 'photo' => Images::upload(Images::jpeg())], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('shows my own pending photo only to me', function () {
    [$trip, [$camper, $other]] = finishedTripWith($this, 2);
    $hash = uploadReviewPhoto($this, $camper, $trip);

    $this->withToken(tokenFor($camper))->get("/api/v1/reviews/photos/{$hash}/480")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->withToken(tokenFor($other))->get("/api/v1/reviews/photos/{$hash}/480")->assertNotFound();
});
