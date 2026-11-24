<?php

use Modules\Billing\Services\CreditLedger;
use Modules\Identity\Models\User;
use Modules\Parties\Models\Party;
use Modules\Shared\Support\JoinCode;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Contracts\WeatherUnavailable;

function codeFor(TripRequest $request, int $offsetWindows = 0): string
{
    return JoinCode::at(base64_decode($request->fresh()->code_secret), JoinCode::counter(now()->getTimestamp()) + $offsetWindows);
}

function scan($test, TripRequest $request, string $code, ?User $as = null)
{
    return $test->withToken(tokenFor($as ?? User::find($request->leader_id)))
        ->postJson("/api/v1/requests/{$request->id}/scan", ['code' => $code]);
}

/** A leader and `$others` ready members in a forming party, and a trip. */
function readyPartyOf($test, int $others = 3, array $trip = []): array
{
    $leader = tripReady();
    $party = makeParty($test, $leader);
    $members = [];
    for ($i = 0; $i < $others; $i++) {
        $members[] = $m = tripReady();
        joinParty($test, $party, $m);
    }

    return [$leader, $party, $members, TripFactory::new()->create(array_merge(['price_tnd' => 50], $trip))];
}

function askAsParty($test, User $leader, Party $party, $trip)
{
    return partyAs($test, $leader)->postJson("/api/v1/trips/{$trip->id}/requests", ['partyId' => $party->id]);
}

function acceptAsOrganiser($test, TripRequest $request): void
{
    $test->withToken(tokenFor(User::find($request->trip->organiser_id)))->postJson("/api/v1/requests/{$request->id}/accept")->assertOk();
}

/** Credits for a certified organiser who publishes in a test (publishing spends them). */
function giveCredits(string $userId, int $credits = 200): void
{
    app(CreditLedger::class)->grant($userId, $credits, 'grant', null, 'test', null, null);
}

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
