<?php

use Illuminate\Support\Facades\Event;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Events\ReviewDecided;

function versionOf($trip, $user): ReviewVersion
{
    return ReviewVersion::query()->findOrFail(Review::query()->where('trip_id', $trip->id)->where('user_id', $user->id)->sole()->latest_version_id);
}

it('approves a stars-only review at once, without a push', function () {
    Event::fake([ReviewDecided::class]);
    [$trip, [$amira]] = finishedTripWith($this);

    saveReview($this, $amira, $trip, ['organiser' => ['stars' => 4, 'text' => '  '], 'place' => ['stars' => 5, 'text' => null, 'photos' => []]])->assertOk();

    $version = versionOf($trip, $amira);
    expect($version->status)->toBe(ReviewVersion::APPROVED)
        ->and($version->decided_by)->toBeNull()
        ->and(Review::query()->sole()->live_version_id)->toBe($version->id)
        ->and(ratingOf('organiser', $trip->organiser_id)['ratings'])->toBe(1);
    Event::assertNotDispatched(ReviewDecided::class);
});

it('still sends words and photos to the admin', function () {
    fakeReviewDisks();
    [$trip, [$amira, $anas]] = finishedTripWith($this, 2);

    saveReview($this, $amira, $trip, ['organiser' => ['stars' => 4, 'text' => 'Great guide'], 'place' => null])->assertOk();
    $hash = uploadReviewPhoto($this, $anas, $trip);
    saveReview($this, $anas, $trip, ['organiser' => null, 'place' => ['stars' => 5, 'text' => null, 'photos' => [$hash]]])->assertOk();

    expect(versionOf($trip, $amira)->status)->toBe(ReviewVersion::PENDING)
        ->and(versionOf($trip, $anas)->status)->toBe(ReviewVersion::PENDING);
});

it('replaces a live review when the edit is stars only', function () {
    [$trip, [$amira]] = finishedTripWith($this);
    approvedReview($this, $amira, $trip, 5, null, 'Lovely');

    saveReview($this, $amira, $trip, ['organiser' => ['stars' => 2, 'text' => null], 'place' => null])->assertOk();

    $version = versionOf($trip, $amira);
    expect($version->status)->toBe(ReviewVersion::APPROVED)
        ->and(Review::query()->sole()->live_version_id)->toBe($version->id)
        ->and($version->organiser_stars)->toBe(2);
});
