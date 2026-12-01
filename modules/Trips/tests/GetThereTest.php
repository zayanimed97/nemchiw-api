<?php

use Illuminate\Support\Facades\Http;
use Modules\Spots\Models\Spot;
use Modules\Trips\Actions\Tick;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\MeetupLocator;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba', 'latitude' => 36.78, 'longitude' => 8.69]);
    config(['trips.ors_key' => 'test-key']);
});

const TUNIS_LINK = 'https://www.google.com/maps/place/Bab+Saadoun/@36.8065,10.1597,17z';
const DRIVERS_LINK = 'https://www.google.com/maps/@36.7801,8.6890,15z';

function orsAnswer(float $metres, float $seconds): array
{
    return ['features' => [['properties' => ['summary' => ['distance' => $metres, 'duration' => $seconds]]]]];
}

it('reads coordinates from a full Google Maps link', function (string $url, float $lat, float $lng) {
    Http::fake();
    expect(app(MeetupLocator::class)->locate($url))->toBe(['lat' => $lat, 'lng' => $lng]);
})->with([
    'at' => [TUNIS_LINK, 36.8065, 10.1597],
    'data' => ['https://www.google.com/maps/place/X/data=!3m1!4b1!4m6!3m5!3d36.8!4d10.15', 36.8, 10.15],
    'q' => ['https://maps.google.com/?q=36.8,10.15', 36.8, 10.15],
    'll' => ['https://maps.google.com/?ll=36.81,10.16&z=12', 36.81, 10.16],
    'destination' => ['https://www.google.com/maps/dir/?api=1&destination=36.82,10.17', 36.82, 10.17],
]);

it('follows a short link to its coordinates', function () {
    Http::fake([
        'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/@36.81,10.16,15z']),
        'www.google.com/*' => Http::response('<html></html>', 200),
    ]);
    expect(app(MeetupLocator::class)->locate('https://maps.app.goo.gl/abc123'))->toBe(['lat' => 36.81, 'lng' => 10.16]);
});

it('gives up on links without coordinates, outside Tunisia, http, or more than 5 hops', function () {
    Http::fake([
        'maps.app.goo.gl/plain' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/Some+Cafe']),
        'maps.app.goo.gl/http' => Http::response('', 302, ['Location' => 'http://www.google.com/maps/@36.81,10.16,15z']),
        'maps.app.goo.gl/loop' => Http::response('', 302, ['Location' => 'https://maps.app.goo.gl/loop']),
        'www.google.com/*' => Http::response('<html></html>', 200),
    ]);
    $locator = app(MeetupLocator::class);
    expect($locator->locate('https://maps.app.goo.gl/plain'))->toBeNull()
        ->and($locator->locate('https://www.google.com/maps/@48.85,2.35,15z'))->toBeNull()
        ->and($locator->locate('https://maps.app.goo.gl/http'))->toBeNull()
        ->and($locator->locate('https://maps.app.goo.gl/loop'))->toBeNull()
        ->and($locator->locate('https://example.com/where'))->toBeNull();
});

it('routes a saved trip from both meeting points', function () {
    Http::fake([
        'api.openrouteservice.org/*' => Http::sequence()
            ->push(orsAnswer(182345, 9530))
            ->push(orsAnswer(6200, 640)),
    ]);
    $id = $this->withToken(tokenFor(certified()))->postJson('/api/v1/trips', campingPayload([
        'meetupUrl' => TUNIS_LINK,
        'transport' => 'both',
        'vehicles' => [['type' => 'louage', 'seats' => 8]],
        'driversMeetupUrl' => DRIVERS_LINK,
        'driversMeetupAt' => '2026-10-16T15:45:00.000Z',
    ]))->assertCreated()->json('id');

    $this->getJson("/api/v1/trips/{$id}")
        ->assertJsonPath('getThere', [
            ['from' => 'meetup', 'km' => 182, 'minutes' => 160, 'estimated' => false],
            ['from' => 'drivers', 'km' => 6, 'minutes' => 10, 'estimated' => false],
        ]);
    $this->getJson('/api/v1/trips')->assertJsonPath('data.0.getThere.0.km', 182);
});

it('falls back to an estimate after three failures', function () {
    Http::fake(['api.openrouteservice.org/*' => Http::response('down', 500)]);
    $id = $this->withToken(tokenFor(certified()))->postJson('/api/v1/trips', campingPayload(['meetupUrl' => TUNIS_LINK]))
        ->assertCreated()->json('id');
    $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('getThere', []);

    app(Tick::class)();
    app(Tick::class)();

    // Bab Saadoun to Ain Draham: about 131 km as the crow flies, × 1.3 by road (170), at 60 km/h.
    $line = $this->getJson("/api/v1/trips/{$id}")->json('getThere.0');
    expect($line['estimated'])->toBeTrue()
        ->and($line['km'])->toBeGreaterThan(160)->toBeLessThan(180)
        ->and($line['minutes'] % 5)->toBe(0)
        ->and(abs($line['minutes'] - $line['km']))->toBeLessThan(5);
    expect(Trip::query()->findOrFail($id)->route_attempts)->toBe(3);
});

it('shows no line when the link has no coordinates', function () {
    Http::fake(['maps.app.goo.gl/*' => Http::response('', 200), 'api.openrouteservice.org/*' => Http::response(orsAnswer(1000, 60))]);
    $id = $this->withToken(tokenFor(certified()))->postJson('/api/v1/trips', campingPayload())->assertCreated()->json('id');
    $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('getThere', [])->assertJsonPath('meetup.lat', null);
    app(Tick::class)();
    $this->getJson("/api/v1/trips/{$id}")->assertJsonPath('getThere', []);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'openrouteservice'));
});

it('gives the meeting points coordinates with their visibility', function () {
    Http::fake(['api.openrouteservice.org/*' => Http::response(orsAnswer(182345, 9530))]);
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload(['meetupUrl' => TUNIS_LINK]))
        ->assertCreated()->json('id');
    $this->withToken(tokenFor($momen))->getJson("/api/v1/trips/{$id}")
        ->assertJsonPath('meetup.lat', 36.8065)->assertJsonPath('meetup.lng', 10.1597);
});

it('routes again when the link changes, not otherwise', function () {
    Http::fake(['api.openrouteservice.org/*' => Http::response(orsAnswer(182345, 9530))]);
    $momen = certified();
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', campingPayload(['meetupUrl' => TUNIS_LINK]))
        ->assertCreated()->json('id');
    Http::assertSentCount(1);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['note' => 'Bring a torch'])->assertOk();
    Http::assertSentCount(1);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['meetupUrl' => 'https://www.google.com/maps/@36.70,10.20,15z'])->assertOk();
    Http::assertSentCount(2);
});

it('never fetches links outside Google Maps', function () {
    Http::fake();
    expect(app(MeetupLocator::class)->locate('https://example.com/where'))->toBeNull()
        ->and(app(MeetupLocator::class)->locate('https://169.254.169.254/latest'))->toBeNull();
    Http::assertNothingSent();
});

it('stops when a Google short link leads off Google', function () {
    Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://evil.example/@36.8,10.1,15z'])]);
    expect(app(MeetupLocator::class)->locate('https://maps.app.goo.gl/x'))->toBeNull();
});
