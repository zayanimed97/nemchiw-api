<?php

use Modules\Billing\Services\CreditLedger;
use Modules\Identity\Models\User;
use Modules\Parties\Models\Party;
use Modules\Shared\Support\JoinCode;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;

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
