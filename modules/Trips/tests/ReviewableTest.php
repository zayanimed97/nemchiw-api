<?php

use Carbon\CarbonImmutable;
use Modules\Trips\Contracts\TripRequests;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

function finishTrip(Trip $trip, string $endsAt = '2026-10-09 13:00:00'): void
{
    $trip->forceFill(['status' => 'finished', 'starts_at' => '2026-10-08 16:00:00', 'ends_at' => $endsAt])->save();
}

it('is reviewable only by scanned members of a finished trip', function () {
    $trip = TripFactory::new()->create();
    $joined = TripRequestFactory::new()->forTrip($trip)->joined()->create();
    $accepted = TripRequestFactory::new()->forTrip($trip)->accepted()->create();
    $pending = TripRequestFactory::new()->forTrip($trip)->create();
    $requests = app(TripRequests::class);

    expect($requests->reviewable($trip->id, $joined->leader_id))->toBeNull(); // not finished yet
    finishTrip($trip);

    expect($requests->reviewable($trip->id, $joined->leader_id))->toBe([
        'tripId' => $trip->id,
        'organiserId' => $trip->organiser_id,
        'placeKind' => 'spot',
        'placeId' => 'ain-draham',
        'placeName' => ['ar' => 'عين دراهم', 'fr' => 'Aïn Draham', 'en' => 'Ain Draham'],
        'endsAt' => '2026-10-09T13:00:00.000Z',
    ]);
    expect($requests->reviewable($trip->id, $accepted->leader_id))->toBeNull()
        ->and($requests->reviewable($trip->id, $pending->leader_id))->toBeNull()
        ->and($requests->reviewable($trip->id, $trip->organiser_id))->toBeNull()
        ->and($requests->reviewable('01jzzzzzzzzzzzzzzzzzzzzzzz', $joined->leader_id))->toBeNull();

    $cancelled = TripFactory::new()->create(['status' => 'cancelled']);
    $was = TripRequestFactory::new()->forTrip($cancelled)->joined()->create();
    expect($requests->reviewable($cancelled->id, $was->leader_id))->toBeNull();
});

it('lets every scanned party member review, not one removed before the scan', function () {
    [$leader, $party, $members, $trip] = readyPartyOf($this);
    askAsParty($this, $leader, $party, $trip)->assertCreated();
    $request = TripRequest::query()->sole();
    acceptAsOrganiser($this, $request);
    partyAs($this, $members[2])->postJson("/api/v1/parties/{$party->id}/leave")->assertOk();
    scan($this, $request, codeFor($request))->assertOk();
    finishTrip($trip);
    $requests = app(TripRequests::class);

    expect($requests->reviewable($trip->id, $leader->id))->not->toBeNull()
        ->and($requests->reviewable($trip->id, $members[0]->id))->not->toBeNull()
        ->and($requests->reviewable($trip->id, $members[1]->id))->not->toBeNull()
        ->and($requests->reviewable($trip->id, $members[2]->id))->toBeNull();
});

it('lists trips that ended in a window with their scanned members', function () {
    $inside = TripFactory::new()->create();
    $a = TripRequestFactory::new()->forTrip($inside)->joined()->create();
    TripRequestFactory::new()->forTrip($inside)->accepted()->create();
    finishTrip($inside, '2026-10-09 13:00:00');
    $before = TripFactory::new()->create();
    TripRequestFactory::new()->forTrip($before)->joined()->create();
    finishTrip($before, '2026-10-08 23:59:59');
    $open = TripFactory::new()->create(['ends_at' => '2026-10-09 12:00:00']);
    TripRequestFactory::new()->forTrip($open)->joined()->create();

    $list = app(TripRequests::class)->finishedEndingBetween(
        CarbonImmutable::parse('2026-10-09 00:00:00'),
        CarbonImmutable::parse('2026-10-10 00:00:00'),
    );

    expect($list)->toBe([[
        'tripId' => $inside->id,
        'organiserId' => $inside->organiser_id,
        'organiserName' => 'Momen',
        'placeName' => ['ar' => 'عين دراهم', 'fr' => 'Aïn Draham', 'en' => 'Ain Draham'],
        'memberIds' => [$a->leader_id],
    ]]);
});

it('counts who went to a place', function () {
    $first = TripFactory::new()->create();
    TripRequestFactory::new()->forTrip($first)->joined()->create();
    TripRequestFactory::new()->forTrip($first)->joined()->create();
    TripRequestFactory::new()->forTrip($first)->accepted()->create();
    finishTrip($first);
    $notYet = TripFactory::new()->create();
    TripRequestFactory::new()->forTrip($notYet)->joined()->create();
    $elsewhere = TripFactory::new()->create(['destination_id' => 'zaghouan']);
    TripRequestFactory::new()->forTrip($elsewhere)->joined()->create();
    finishTrip($elsewhere);

    expect(app(TripRequests::class)->wentTo('spot', 'ain-draham'))->toBe(2)
        ->and(app(TripRequests::class)->wentTo('trail', 'ain-draham'))->toBe(0);
});
