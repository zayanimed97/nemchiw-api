<?php

use Modules\Identity\Models\User;
use Modules\Organisers\Models\Organiser;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\Trip;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba']);
});

function contactOrganiser(): User
{
    $user = tripReady(['first_name' => 'Momen']);
    Organiser::query()->create(['user_id' => $user->id, 'certified_at' => now(), 'public_phone' => '+21671000000']);
    giveCredits($user->id);

    return $user;
}

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'kind' => 'camping', 'title' => 'Two nights under the cork oaks', 'description' => 'Tents, fire, stars.',
        'destination' => ['kind' => 'spot', 'id' => 'ain-draham'],
        'meetupUrl' => 'https://maps.app.goo.gl/abc123', 'meetupAt' => '2026-10-16T15:30:00.000Z',
        'startsAt' => '2026-10-16T16:00:00.000Z', 'endsAt' => '2026-10-18T13:00:00.000Z',
        'seats' => 8, 'priceTnd' => 120, 'womenOnly' => false,
    ], $overrides);
}

it('lets the organiser name a trip contact and clear it', function () {
    $token = tokenFor(contactOrganiser());
    $contact = ['name' => 'Office', 'phone' => '+21671222333', 'locale' => 'fr'];

    $id = $this->withToken($token)->postJson('/api/v1/trips', contactPayload(['tripContact' => $contact]))
        ->assertCreated()->assertJsonPath('tripContact', $contact)->json('id');
    expect(Trip::query()->find($id)->only(['contact_name', 'contact_phone', 'contact_locale']))
        ->toBe(['contact_name' => 'Office', 'contact_phone' => '+21671222333', 'contact_locale' => 'fr']);

    $this->withToken($token)->postJson("/api/v1/trips/{$id}", ['tripContact' => null])->assertOk()->assertJsonPath('tripContact', null);
    expect(Trip::query()->find($id)->contact_phone)->toBeNull();
});

it('refuses a trip contact with a number that is not Tunisian', function () {
    $this->withToken(tokenFor(contactOrganiser()))
        ->postJson('/api/v1/trips', contactPayload(['tripContact' => ['name' => 'Office', 'phone' => '0033600000000', 'locale' => 'fr']]))
        ->assertStatus(422);
});

it('never shows the trip contact to campers', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    $request->trip->update(['contact_name' => 'Office', 'contact_phone' => '+21671222333', 'contact_locale' => 'ar']);

    $this->withToken(tokenFor(User::find($request->leader_id)))->getJson("/api/v1/trips/{$request->trip_id}")
        ->assertOk()->assertJsonMissingPath('tripContact');
});
