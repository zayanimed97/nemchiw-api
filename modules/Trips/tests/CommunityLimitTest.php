<?php

use Modules\Spots\Models\Spot;

beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba', 'latitude' => 36.78, 'longitude' => 8.69]);
});

function communityHike(string $day, array $overrides = []): array
{
    return weekendCamping(array_merge([
        'kind' => 'hike_community', 'priceTnd' => null, 'seats' => 10,
        'meetupAt' => "{$day}T07:30:00.000Z", 'startsAt' => "{$day}T08:00:00.000Z", 'endsAt' => "{$day}T15:00:00.000Z",
    ], $overrides));
}

it('allows 2 community hikes a month per host, cancelled ones not counted', function () {
    $host = tripReady();
    $first = $this->withToken(tokenFor($host))->postJson('/api/v1/trips', communityHike('2026-12-06'))->assertCreated()->json('id');
    $this->withToken(tokenFor($host))->postJson('/api/v1/trips', communityHike('2026-12-13'))->assertCreated();

    $this->withToken(tokenFor($host))->postJson('/api/v1/trips', communityHike('2026-12-20'))
        ->assertStatus(422)->assertJsonPath('code', 'community_limit')->assertJsonPath('details.month', '2026-12');
    $this->withToken(tokenFor($host))->postJson('/api/v1/trips', communityHike('2027-01-03'))->assertCreated();

    $this->withToken(tokenFor($host))->postJson("/api/v1/trips/{$first}/cancel", ['reason' => 'Not enough people this time.'])->assertOk();
    $this->withToken(tokenFor($host))->postJson('/api/v1/trips', communityHike('2026-12-20'))->assertCreated();
});

it('caps a community hike at 12 people', function () {
    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/trips', communityHike('2026-12-06', ['seats' => 13]))
        ->assertStatus(422)->assertJsonValidationErrors('seats');
});

it('keeps certified organisers off community hikes', function () {
    $this->withToken(tokenFor(organiserWith(10)))->postJson('/api/v1/trips', communityHike('2026-12-06'))
        ->assertStatus(422)->assertJsonValidationErrors('kind');
});

it('takes the two new trip report reasons', function () {
    expect(config('reports.reasons.trip'))->toContain('asked_for_money', 'organiser_not_leading');
});
