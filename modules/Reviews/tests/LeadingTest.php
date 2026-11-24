<?php

use Modules\Reviews\Contracts\LeaderFlags;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

function answerLeading($test, $camper, $trip, bool $led)
{
    return $test->withToken(tokenFor($camper))->postJson("/api/v1/trips/{$trip->id}/leading", ['led' => $led]);
}

it('keeps a scanned camper\'s answer, once per trip, changeable', function () {
    [$trip, [$amira]] = finishedTripWith($this);

    answerLeading($this, $amira, $trip, false)->assertOk()->assertJson(['led' => false]);
    answerLeading($this, $amira, $trip, true)->assertOk()->assertJson(['led' => true]);

    expect(app(LeaderFlags::class)->tripsFlagged($trip->organiser_id))->toBe([]);
});

it('flags a trip and its organiser after two "no" from different campers', function () {
    [$trip, [$a, $b]] = finishedTripWith($this, 2);

    answerLeading($this, $a, $trip, false);
    expect(app(LeaderFlags::class)->flaggedOrganiserIds())->toBe([]);
    answerLeading($this, $b, $trip, false);

    expect(app(LeaderFlags::class)->flaggedOrganiserIds())->toBe([$trip->organiser_id])
        ->and(app(LeaderFlags::class)->tripsFlagged($trip->organiser_id))->toBe([$trip->id]);
});

it('refuses someone who was not scanned on the trip', function () {
    [$trip] = finishedTripWith($this);

    answerLeading($this, tripReady(), $trip, false)->assertStatus(422)->assertJsonPath('code', 'review_closed');
});

it('never shows the answer in the public reviews', function () {
    [$trip, [$amira]] = finishedTripWith($this);
    answerLeading($this, $amira, $trip, false);

    expect(json_encode($this->getJson("/api/v1/organisers/{$trip->organiser_id}/reviews")->json()))->not->toContain('led');
});
