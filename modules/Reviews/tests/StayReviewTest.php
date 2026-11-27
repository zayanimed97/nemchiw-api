<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Testing\Images;
use Modules\Reviews\Actions\DecideReview;
use Modules\Reviews\Actions\SendInvites;
use Modules\Reviews\Models\Review;
use Modules\Shared\Events\StayReviewInviteDue;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

/** Amira's stay (Fri 6 – Sun 8 Nov), scanned, then the clock moved to after check-out. */
function finishedStay($test, string $at = '2026-11-08 13:00'): array
{
    [$booking, $token, $hedi] = acceptedStay($test);
    $test->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();
    $test->travelTo(CarbonImmutable::parse($at, 'Africa/Tunis'));

    return [$booking, $token, $hedi];
}

it('invites every scanned member the morning after check-out, once', function () {
    Event::fake([StayReviewInviteDue::class]);
    [$booking] = finishedStay($this, '2026-11-09 08:59');
    app(SendInvites::class)();
    Event::assertNotDispatched(StayReviewInviteDue::class);

    $this->travelTo(CarbonImmutable::parse('2026-11-09 09:05', 'Africa/Tunis'));
    app(SendInvites::class)();
    app(SendInvites::class)();

    Event::assertDispatchedTimes(StayReviewInviteDue::class, 1);
    Event::assertDispatched(StayReviewInviteDue::class, fn ($e) => $e->bookingId === $booking->id && $e->userId === $booking->leader_id);
});

it('saves a stay review with only the place part', function () {
    [$booking, $token] = finishedStay($this);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 5, 'text' => 'Lovely pines']])
        ->assertOk()->assertJsonPath('status', 'pending');
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['organiser' => ['stars' => 4]])
        ->assertStatus(422);

    $review = Review::query()->where('booking_id', $booking->id)->sole();
    expect($review->trip_id)->toBeNull()->and($review->organiser_id)->toBeNull()
        ->and($review->place_kind)->toBe('centre')->and($review->place_id)->toBe('pins-de-tabarka');
});

it('counts an approved stay review in the centre’s rating', function () {
    [$booking, $token] = finishedStay($this);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 4, 'text' => 'Quiet and clean']])->assertOk();
    $version = Review::query()->where('booking_id', $booking->id)->sole()->latest_version_id;

    app(DecideReview::class)->approve($version, 'admin-1');

    $rating = DB::table('ratings')->where('subject_type', 'centre')->where('subject_id', 'pins-de-tabarka')->first();
    expect($rating->stars_sum)->toBe(4)->and($rating->stars_count)->toBe(1)->and($rating->went)->toBe(6);
});

it('counts a stars-only stay review at once', function () {
    [$booking, $token] = finishedStay($this);
    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 4]])->assertOk();

    $rating = DB::table('ratings')->where('subject_type', 'centre')->where('subject_id', 'pins-de-tabarka')->first();
    expect($rating->stars_count)->toBe(1);
});

it('closes the review window 7 days after check-out', function () {
    [$booking, $token] = finishedStay($this, '2026-11-15 12:01');

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 5]])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('refuses a review before check-out or from someone not scanned', function () {
    [$booking, $token] = acceptedStay($this);

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 5]])
        ->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('takes photos for a stay review and lists them on it', function () {
    Storage::fake('review_photos_private');
    [$booking, $token] = finishedStay($this);

    $hash = $this->withToken($token)
        ->post('/api/v1/reviews/photos', ['bookingId' => $booking->id, 'photo' => Images::upload(Images::jpeg())], ['Accept' => 'application/json'])
        ->assertOk()->json('hash');

    $this->withToken($token)->postJson("/api/v1/bookings/{$booking->id}/review", ['place' => ['stars' => 5, 'photos' => [$hash]]])
        ->assertOk()->assertJsonPath('place.photos.0.hash', $hash);
});
