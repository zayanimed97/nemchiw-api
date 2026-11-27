<?php

use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreMember;
use Modules\Identity\Contracts\People;
use Modules\Shared\Errors\ApiException;
use Modules\Spots\Models\Spot;
use Modules\Trails\Models\Trail;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

it('is trip-ready with a photo that has not been checked', function () {
    $sami = unverified();

    expect(app(People::class)->tripReadiness($sami->id))->toMatchArray(['ready' => true, 'verifiedPhoto' => false]);
    $this->withToken(tokenFor($sami))->postJson('/api/v1/trips/'.TripFactory::new()->create()->id.'/requests')->assertCreated();
});

it('keeps verified-only trips for people whose photo passed the check', function () {
    $trip = TripFactory::new()->create(['verified_only' => true]);

    $this->withToken(tokenFor(unverified()))->postJson("/api/v1/trips/{$trip->id}/requests")
        ->assertStatus(403)->assertJsonPath('code', 'verified_required');
    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/trips/{$trip->id}/requests")->assertCreated();
});

it('asks women on a women-only trip for the check too', function () {
    $trip = TripFactory::new()->create(['women_only' => true]);

    $this->withToken(tokenFor(unverified(['gender' => 'female'])))->postJson("/api/v1/trips/{$trip->id}/requests")
        ->assertStatus(403)->assertJsonPath('code', 'verified_required');
    $this->withToken(tokenFor(unverified(['gender' => 'male'])))->postJson("/api/v1/trips/{$trip->id}/requests")
        ->assertStatus(403)->assertJsonPath('code', 'women_only_required');
});

it('saves verified-only, shows it, and locks it once someone is accepted', function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload(['verifiedOnly' => true]))
        ->assertCreated()->assertJsonPath('verifiedOnly', true)->json('id');
    $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('verifiedOnly', true);

    TripRequestFactory::new()->accepted()->forTrip(Trip::query()->findOrFail($id))->create();
    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['verifiedOnly' => false])
        ->assertStatus(409)->assertJsonPath('code', 'trip_locked');
});

it('turns verified-only on with women-only', function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
    $id = $this->withToken(tokenFor(certified(['gender' => 'female'])))->postJson('/api/v1/trips', campingPayload(['womenOnly' => true, 'verifiedOnly' => false]))
        ->assertCreated()->json('id');

    $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('verifiedOnly', true);
});

it('lists an unverified party member as not_verified on a verified-only trip', function () {
    $leader = tripReady(['first_name' => 'Leila']);
    $party = makeParty($this, $leader);
    $trip = TripFactory::new()->create(['verified_only' => true]);
    $rim = unverified(['first_name' => 'Rim']);
    joinParty($this, $party, $rim);

    $blockers = partyAs($this, $leader)->getJson("/api/v1/parties/{$party->id}/readiness?trip={$trip->id}")->assertOk()->json('blockers');
    expect($blockers)->toHaveCount(1)
        ->and($blockers[0])->toMatchArray(['userId' => $rim->id, 'reason' => 'not_verified', 'missing' => []]);
});

it('asks for the check before an organiser application', function () {
    $this->withToken(tokenFor(unverified()))->postJson('/api/v1/me/organiser-application', ['name' => 'Rando Nord', 'regions' => ['jendouba'], 'experienceYears' => 6, 'publicPhone' => '+21671000000'])
        ->assertStatus(403)->assertJsonPath('code', 'verified_required');
});

it('links only a verified person as a centre manager', function () {
    $centre = Centre::factory()->create();

    expect(fn () => app(LinkManager::class)->link($centre->id, unverified()->id))
        ->toThrow(ApiException::class, 'The manager must pass the photo check first');
    app(LinkManager::class)->link($centre->id, tripReady()->id);
    expect(CentreMember::query()->count())->toBe(1);
});

it('needs a verified photo to host a community hike', function () {
    $this->travelTo('2026-10-10 10:00:00');
    Trail::factory()->create(['id' => 'water-temple']);
    $hike = fn ($user) => $this->withToken(tokenFor($user))->postJson('/api/v1/trips', campingPayload([
        'kind' => 'hike_community', 'destination' => ['kind' => 'trail', 'id' => 'water-temple'], 'priceTnd' => null,
        'endsAt' => '2026-10-16T19:00:00.000Z',
    ]));

    $hike(unverified())->assertStatus(403)->assertJsonPath('code', 'verified_required');
    $hike(tripReady())->assertCreated();
});

it('lets only a woman host a women-only trip', function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);

    $this->withToken(tokenFor(certified(['gender' => 'male'])))->postJson('/api/v1/trips', campingPayload(['womenOnly' => true]))
        ->assertStatus(403)->assertJsonPath('code', 'women_only_required');
    $leila = certified(['gender' => 'female']);
    $id = $this->withToken(tokenFor($leila))->postJson('/api/v1/trips', campingPayload(['womenOnly' => true]))->assertCreated()->json('id');

    $sami = certified(['gender' => 'male']);
    $mine = $this->withToken(tokenFor($sami))->postJson('/api/v1/trips', campingPayload())->assertCreated()->json('id');
    $this->withToken(tokenFor($sami))->postJson("/api/v1/trips/{$mine}", ['womenOnly' => true])
        ->assertStatus(403)->assertJsonPath('code', 'women_only_required');
});
