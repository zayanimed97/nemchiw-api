<?php

use Modules\Identity\Contracts\Accounts;
use Modules\Shared\Events\TripFinished;
use Modules\Spots\Factories\SpotFactory;
use Modules\Spots\Models\Spot;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    fakeReviewDisks();
    SpotFactory::new()->create(['id' => 'ain-draham']);
});

it('shows New until 3 ratings', function () {
    [$trip, $campers] = finishedTripWith($this, 3);
    approvedReview($this, $campers[0], $trip, 5, null);
    approvedReview($this, $campers[1], $trip, 4, null);
    expect(ratingOf('organiser', $trip->organiser_id))->toBe(['average' => null, 'ratings' => 2, 'reviews' => 0, 'went' => null]);

    approvedReview($this, $campers[2], $trip, 4, null);

    expect(ratingOf('organiser', $trip->organiser_id))->toBe(['average' => 4.3, 'ratings' => 3, 'reviews' => 0, 'went' => null]);
});

it('counts stars-only reviews but does not list them', function () {
    [$trip, $campers] = finishedTripWith($this, 3);
    approvedReview($this, $campers[0], $trip, 5, 5, 'Words');
    approvedReview($this, $campers[1], $trip, 3, 3);
    approvedReview($this, $campers[2], $trip, 4, 4, '   ');

    expect(ratingOf('organiser', $trip->organiser_id))->toMatchArray(['average' => 4.0, 'ratings' => 3, 'reviews' => 1])
        ->and(ratingOf('spot', 'ain-draham'))->toMatchArray(['average' => 4.0, 'ratings' => 3, 'reviews' => 1, 'went' => 3]);
});

it('answers zeroes for a subject nobody rated', function () {
    expect(ratingOf('spot', 'nowhere'))->toBe(['average' => null, 'ratings' => 0, 'reviews' => 0, 'went' => 0])
        ->and(ratingOf('organiser', 'someone'))->toBe(['average' => null, 'ratings' => 0, 'reviews' => 0, 'went' => null]);
});

it('counts who went when a trip finishes', function () {
    [$trip] = finishedTripWith($this, 2);

    event(new TripFinished($trip->id));

    expect(ratingOf('spot', 'ain-draham')['went'])->toBe(2);
});

it('takes a banned author out of the averages and back', function () {
    [$trip, $campers] = finishedTripWith($this, 4);
    approvedReview($this, $campers[0], $trip, 1, 1, 'Awful');
    foreach ([1, 2, 3] as $i) {
        approvedReview($this, $campers[$i], $trip, 5, 5, 'Great');
    }
    $organiser = ratingOf('organiser', $trip->organiser_id);
    $place = ratingOf('spot', 'ain-draham');
    expect($organiser['average'])->toBe(4.0);

    $this->travel(1)->minutes();
    $t0 = Spot::query()->find('ain-draham')->updated_at;
    app(Accounts::class)->ban($campers[0]->id, 'Fake profile', 'admin-1');
    expect(ratingOf('organiser', $trip->organiser_id))->toMatchArray(['average' => 5.0, 'ratings' => 3, 'reviews' => 3]);
    $t1 = Spot::query()->find('ain-draham')->updated_at;
    expect($t1->gt($t0))->toBeTrue();

    $this->travel(1)->minutes();
    app(Accounts::class)->unban($campers[0]->id, 'admin-1');
    expect(ratingOf('organiser', $trip->organiser_id))->toBe($organiser)
        ->and(ratingOf('spot', 'ain-draham'))->toBe($place)
        ->and(Spot::query()->find('ain-draham')->updated_at->gt($t1))->toBeTrue();
});
