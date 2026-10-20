<?php

use Modules\Identity\Contracts\Accounts;
use Modules\Organisers\Models\Organiser;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it("cancels a banned organiser's trips without counting it", function () {
    $trip = TripFactory::new()->create();
    $joined = TripRequestFactory::new()->forTrip($trip)->joined()->create();
    $pending = TripRequestFactory::new()->forTrip($trip)->create();
    Organiser::query()->updateOrCreate(['user_id' => $trip->organiser_id], []);

    app(Accounts::class)->ban($trip->organiser_id, 'Unsafe', 'admin-1');

    expect($trip->fresh()->status)->toBe('cancelled')
        ->and($joined->fresh()->status)->toBe('cancelled')
        ->and($pending->fresh()->status)->toBe('declined');
    expect(Organiser::query()->find($trip->organiser_id)->cancelled_trips)->toBe(0)
        ->and(Organiser::query()->find($trip->organiser_id)->cancelled_campers)->toBe(0);
});

it("withdraws a banned camper's open request", function () {
    $request = TripRequestFactory::new()->accepted()->create();
    $finished = TripFactory::new()->create(['status' => 'finished']);
    $done = TripRequestFactory::new()->forTrip($finished)->joined()->create(['leader_id' => $request->leader_id]);

    app(Accounts::class)->ban($request->leader_id, 'Harassment', 'admin-1');

    expect($request->fresh()->status)->toBe('withdrawn')
        ->and($done->fresh()->status)->toBe('joined');
});
