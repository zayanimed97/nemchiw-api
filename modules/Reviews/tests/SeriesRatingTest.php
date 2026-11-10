<?php

use Modules\Identity\Contracts\Accounts;
use Modules\Spots\Factories\SpotFactory;
use Modules\Trips\Models\TripSeries;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
});

/** Two finished dates of one series by the same organiser, two campers each. */
function seriesWithTwoDates($test): array
{
    [$first, $a] = finishedTripWith($test, 2);
    TripSeries::backfill();
    $first->refresh();
    [$second, $b] = finishedTripWith($test, 2, ['organiser_id' => $first->organiser_id, 'series_id' => $first->series_id]);

    return [$first, $second, [...$a, ...$b]];
}

it('adds up the ratings of every date of a series', function () {
    [$first, $second, $campers] = seriesWithTwoDates($this);
    approvedReview($this, $campers[0], $first, 5, null);
    approvedReview($this, $campers[1], $first, 4, null);
    approvedReview($this, $campers[2], $second, 3, null, 'Good walk');

    expect(ratingOf('series', $first->series_id))->toMatchArray(['average' => 4.0, 'ratings' => 3, 'reviews' => 1]);
});

it('keeps another series out of it', function () {
    [$first, , $campers] = seriesWithTwoDates($this);
    [$other, $others] = finishedTripWith($this, 1, ['organiser_id' => $first->organiser_id]);
    TripSeries::backfill();
    approvedReview($this, $others[0], $other->fresh(), 1, null);
    approvedReview($this, $campers[0], $first, 5, null);

    expect(ratingOf('series', $first->series_id)['ratings'])->toBe(1);
});

it('takes a banned author out of the series rating', function () {
    [$first, , $campers] = seriesWithTwoDates($this);
    approvedReview($this, $campers[0], $first, 1, null);
    approvedReview($this, $campers[1], $first, 5, null);

    app(Accounts::class)->ban($campers[0]->id, 'Fake profile', 'admin-1');

    expect(ratingOf('series', $first->series_id)['ratings'])->toBe(1);
});

it('lists the reviews of a series and shows its rating on the trip', function () {
    [$first, $second, $campers] = seriesWithTwoDates($this);
    approvedReview($this, $campers[0], $first, 5, null, 'Lovely');
    approvedReview($this, $campers[2], $second, 4, null, 'Steep');

    $this->getJson("/api/v1/series/{$first->series_id}/reviews")->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/trips/{$second->id}")->assertJsonPath('series.rating.count', 2);
});

it('leaves the organiser rating as it was', function () {
    [$first, , $campers] = seriesWithTwoDates($this);
    approvedReview($this, $campers[0], $first, 5, null);

    expect(ratingOf('organiser', $first->organiser_id)['ratings'])->toBe(1);
});
