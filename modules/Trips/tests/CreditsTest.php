<?php

use Illuminate\Support\Facades\DB;
use Modules\Billing\Services\CreditLedger;
use Modules\Identity\Models\User;
use Modules\Spots\Models\Spot;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Contracts\WeatherUnavailable;

/** Saturday 17 to Sunday 18 October 2026: 2 + 2 credits. */
function weekendCamping(array $overrides = []): array
{
    return array_merge([
        'kind' => 'camping', 'title' => 'Cork oak weekend', 'description' => 'Tents, fire, stars.',
        'destination' => ['kind' => 'spot', 'id' => 'ain-draham'],
        'meetupUrl' => 'https://maps.app.goo.gl/abc123', 'meetupAt' => '2026-10-17T07:30:00.000Z',
        'startsAt' => '2026-10-17T08:00:00.000Z', 'endsAt' => '2026-10-18T13:00:00.000Z',
        'seats' => 8, 'priceTnd' => 120, 'womenOnly' => false,
    ], $overrides);
}

/** A PlaceWeather stand-in: a verdict per date, or unavailable. */
function fakeWeather(array $verdicts = [], bool $down = false): void
{
    app()->instance(PlaceWeather::class, new class($verdicts, $down) implements PlaceWeather
    {
        public function __construct(private array $verdicts, private bool $down) {}

        public function days(string $placeKind, float $latitude, float $longitude, array $dates): array
        {
            if ($this->down) {
                throw new WeatherUnavailable('down');
            }

            return array_map(fn (string $d) => ['date' => $d, 'verdict' => $this->verdicts[$d] ?? 'good',
                'reasons' => ($this->verdicts[$d] ?? 'good') === 'avoid' ? [['kind' => 'gusts', 'level' => 'avoid', 'speed' => 65]] : []], $dates);
        }
    });
}

function organiserWith(int $credits): User
{
    $user = creditsOrganiser(['first_name' => 'Momen']);
    if ($credits > 0) {
        app(CreditLedger::class)->grant($user->id, $credits, 'trial', null, null, null, null);
    }

    return $user;
}

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    Spot::factory()->create(['id' => 'ain-draham', 'governorate' => 'jendouba', 'latitude' => 36.78, 'longitude' => 8.69]);
    fakeWeather();
});

it('spends the cost when a trip is published and saves the forecast', function () {
    $momen = organiserWith(10);

    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->assertCreated()
        ->assertJsonPath('creditsSpent', 4)->assertJsonPath('datesLocked', false)->json('id');

    expect(app(CreditLedger::class)->balance($momen->id))->toBe(6)
        ->and(Trip::query()->sole()->credits_spent)->toBe(4)
        ->and(DB::table('trip_weather_checks')->where('trip_id', $id)->value('reason'))->toBe('create');
});

it('publishes nothing when the credits are short', function () {
    $momen = organiserWith(2);

    $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())
        ->assertStatus(402)->assertJsonPath('code', 'not_enough_credits')->assertJsonPath('details', ['needed' => 4, 'balance' => 2]);
    expect(Trip::query()->count())->toBe(0)->and(app(CreditLedger::class)->balance($momen->id))->toBe(2);
});

it('spends on a draft waiting for its own pending place', function () {
    $momen = organiserWith(10);
    Spot::factory()->create(['id' => 'my-cove', 'status' => 'pending', 'created_by' => $momen->id]);

    $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping(['destination' => ['kind' => 'spot', 'id' => 'my-cove']]))
        ->assertCreated()->assertJsonPath('status', 'draft');
    expect(app(CreditLedger::class)->balance($momen->id))->toBe(6);
});

it('publishes a community hike for nothing', function () {
    $host = tripReady();

    $this->withToken(tokenFor($host))->postJson('/api/v1/trips', weekendCamping([
        'kind' => 'hike_community', 'priceTnd' => null, 'endsAt' => '2026-10-17T15:00:00.000Z',
    ]))->assertCreated()->assertJsonPath('creditsSpent', null);
});

it('settles a date change before anyone is accepted', function () {
    $momen = organiserWith(10);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->json('id');

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", [
        'meetupAt' => '2026-10-16T14:30:00.000Z', 'startsAt' => '2026-10-16T15:00:00.000Z', 'endsAt' => '2026-10-17T13:00:00.000Z',
    ])->assertOk()->assertJsonPath('creditsSpent', 3);

    expect(app(CreditLedger::class)->balance($momen->id))->toBe(7)
        ->and(DB::table('trip_weather_checks')->where('trip_id', $id)->orderBy('created_at')->pluck('reason')->all())->toBe(['create', 'date_change']);
});

it('refuses a date change the balance cannot pay and keeps the old dates', function () {
    $momen = organiserWith(4);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->json('id');

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", [
        'meetupAt' => '2026-10-16T14:30:00.000Z', 'startsAt' => '2026-10-16T15:00:00.000Z',
    ])->assertStatus(402)->assertJsonPath('code', 'not_enough_credits');

    $trip = Trip::query()->sole();
    expect($trip->starts_at->toIso8601String())->toBe('2026-10-17T08:00:00+00:00')
        ->and($trip->credits_spent)->toBe(4)
        ->and(app(CreditLedger::class)->balance($momen->id))->toBe(0);
});

it('fixes the dates once someone has been accepted, even after they leave', function () {
    $momen = organiserWith(10);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->json('id');
    $amira = tripReady(['first_name' => 'Amira', 'gender' => 'female']);
    $requestId = $this->withToken(tokenFor($amira))->postJson("/api/v1/trips/{$id}/requests", [])->json('myRequest.id');
    $this->withToken(tokenFor($momen))->postJson("/api/v1/requests/{$requestId}/accept")->assertOk();
    $this->withToken(tokenFor($amira))->postJson("/api/v1/requests/{$requestId}/withdraw")->assertOk();

    expect(TripRequest::query()->find($requestId)->status)->toBe('withdrawn');
    $this->withToken(tokenFor($momen))->getJson("/api/v1/trips/{$id}")->assertJsonPath('datesLocked', true);
    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['endsAt' => '2026-10-18T15:00:00.000Z'])
        ->assertStatus(409)->assertJsonPath('code', 'trip_locked');
});

it('fixes the place once the trip is published', function () {
    $momen = organiserWith(10);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->json('id');
    Spot::factory()->create(['id' => 'cap-serrat']);

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['destination' => ['kind' => 'spot', 'id' => 'cap-serrat']])
        ->assertStatus(409)->assertJsonPath('code', 'trip_locked');
});

it('quotes the cost, the balance and the forecast per day', function () {
    fakeWeather(['2026-10-17' => 'avoid']);
    $momen = organiserWith(12);

    $this->withToken(tokenFor($momen))->getJson('/api/v1/trips/quote?'.http_build_query([
        'kind' => 'camping', 'startsAt' => '2026-10-17T08:00:00.000Z', 'endsAt' => '2026-10-18T13:00:00.000Z',
        'destinationKind' => 'spot', 'destinationId' => 'ain-draham',
    ]))->assertOk()->assertJson([
        'credits' => 4, 'balance' => 12, 'spent' => null, 'weather' => 'ok',
        'days' => [
            ['date' => '2026-10-17', 'weekend' => true, 'holiday' => null, 'credits' => 2, 'verdict' => 'avoid'],
            ['date' => '2026-10-18', 'weekend' => true, 'holiday' => null, 'credits' => 2, 'verdict' => 'good'],
        ],
    ]);
});

it('quotes without a forecast when the weather is unavailable', function () {
    fakeWeather(down: true);
    $momen = organiserWith(12);

    $this->withToken(tokenFor($momen))->getJson('/api/v1/trips/quote?'.http_build_query([
        'kind' => 'hike_community', 'startsAt' => '2026-10-17T08:00:00.000Z', 'endsAt' => '2026-10-17T13:00:00.000Z',
        'destinationKind' => 'spot', 'destinationId' => 'ain-draham',
    ]))->assertOk()->assertJsonPath('credits', 0)->assertJsonPath('weather', 'unavailable')->assertJsonPath('days.0.verdict', null);
});

it('quotes what a trip already spent when editing', function () {
    $momen = organiserWith(10);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping())->json('id');

    $this->withToken(tokenFor($momen))->getJson('/api/v1/trips/quote?'.http_build_query([
        'kind' => 'camping', 'startsAt' => '2026-10-16T15:00:00.000Z', 'endsAt' => '2026-10-17T13:00:00.000Z',
        'destinationKind' => 'spot', 'destinationId' => 'ain-draham', 'tripId' => $id,
    ]))->assertOk()->assertJsonPath('credits', 3)->assertJsonPath('spent', 4)->assertJsonPath('balance', 6);
});

it('never switches a trip between free community and paid kinds', function () {
    $momen = organiserWith(10);
    $id = $this->withToken(tokenFor($momen))->postJson('/api/v1/trips', weekendCamping(['kind' => 'hike_pro', 'endsAt' => '2026-10-17T15:00:00.000Z']))->json('id');

    $this->withToken(tokenFor($momen))->postJson("/api/v1/trips/{$id}", ['kind' => 'hike_community', 'priceTnd' => null])
        ->assertStatus(422)->assertJsonValidationErrors('kind');
});
