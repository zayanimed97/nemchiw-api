<?php

use Modules\Identity\Models\User;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

it('lists friends and removes them silently, one direction only', function () {
    $leader = User::factory()->create(['first_name' => 'Hamza']);
    $amine = User::factory()->create(['first_name' => 'Amine']);
    $party = makeParty($this, $leader);
    joinParty($this, $party, $amine);

    partyAs($this, $leader)->getJson('/api/v1/me/friends')->assertOk()
        ->assertJsonPath('data.0.person.firstName', 'Amine')
        ->assertJsonPath('data.0.reason', ['kind' => 'party'])
        ->assertJsonStructure(['data' => [['person', 'reason', 'since']]]);

    partyAs($this, $leader)->postJson("/api/v1/me/friends/{$amine->id}/remove")->assertNoContent();

    partyAs($this, $leader)->getJson('/api/v1/me/friends')->assertJsonPath('data', []);
    partyAs($this, $amine)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.firstName', 'Hamza');
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/me/friends')->assertUnauthorized();
    $this->postJson('/api/v1/parties')->assertUnauthorized();
});

it('shows a friend with the trips you shared', function () {
    $me = User::factory()->create();
    $amine = User::factory()->create(['first_name' => 'Amine']);
    $party = makeParty($this, $me);
    joinParty($this, $party, $amine);
    $trip = TripFactory::new()->create(['title' => 'Chambi']);
    $request = TripRequestFactory::new()->joined()->forTrip($trip)->create(['leader_id' => $me->id]);
    TripRequestMember::query()->create(['request_id' => $request->id, 'user_id' => $amine->id, 'scanned_at' => now()]);

    partyAs($this, $me)->getJson("/api/v1/me/friends/{$amine->id}")->assertOk()
        ->assertJsonPath('person.firstName', 'Amine')
        ->assertJsonPath('reason', ['kind' => 'party'])
        ->assertJsonPath('tripsTogether', 1)
        ->assertJsonPath('trips.0.id', $trip->id)
        ->assertJsonPath('trips.0.title', 'Chambi')
        ->assertJsonPath('trips.0.others', 0)
        ->assertJsonPath('trips.0.otherName', null)
        ->assertJsonStructure(['since', 'trips' => [['id', 'title', 'place', 'startsAt', 'cover', 'others', 'otherName']]]);
});

it('hides people who are not friends', function () {
    $me = User::factory()->create();
    $stranger = User::factory()->create();

    partyAs($this, $me)->getJson("/api/v1/me/friends/{$stranger->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('adds tripsTogether to the list', function () {
    $me = User::factory()->create();
    $amine = User::factory()->create(['first_name' => 'Amine']);
    $party = makeParty($this, $me);
    joinParty($this, $party, $amine);

    partyAs($this, $me)->getJson('/api/v1/me/friends')->assertOk()->assertJsonPath('data.0.tripsTogether', 0);
});
