<?php

use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('stores what a member carried, with who carried it', function () {
    [$network, , [$amira, $anas]] = safetyTrip($this);

    $this->withToken(tokenFor($anas))->postJson("/api/v1/safety/{$network->id}/statuses", [
        'entries' => [safetyEntry($network, 1, ['battery' => 9, 'statusAt' => now()->subMinutes(4)->getTimestamp()])],
    ])->assertOk()->assertJsonPath('stored', 1);

    $row = DB::table('safety_statuses')->where(['network_id' => $network->id, 'member_index' => 1])->sole();
    expect($row->battery)->toBe(9)->and($row->via_user_id)->toBe($anas->id);
});

it('keeps the newest status when an older one arrives late', function () {
    [$network, , [$amira, $anas]] = safetyTrip($this);
    $token = tokenFor($anas);
    $this->withToken($token)->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [safetyEntry($network, 1, ['battery' => 50])]])->assertOk();

    $this->withToken($token)->postJson("/api/v1/safety/{$network->id}/statuses", [
        'entries' => [safetyEntry($network, 1, ['battery' => 70, 'statusAt' => now()->subMinutes(10)->getTimestamp()])],
    ])->assertOk()->assertJsonPath('stored', 0);

    expect(DB::table('safety_statuses')->where('member_index', 1)->value('battery'))->toBe(50);
});

it('skips entries from the future, with a bad MAC or an unknown index', function () {
    [$network, , [$amira]] = safetyTrip($this);
    $bad = base64_decode(safetyEntry($network, 1));
    $bad[23] = chr(ord($bad[23]) ^ 1);

    $this->withToken(tokenFor($amira))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [
        safetyEntry($network, 1, ['statusAt' => now()->addMinutes(6)->getTimestamp()]),
        base64_encode($bad),
        safetyEntry($network, 9),
    ]])->assertOk()->assertJsonPath('stored', 0);
});

it('takes uploads only from members', function () {
    [$network] = safetyTrip($this);

    $this->withToken(tokenFor(tripReady()))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [safetyEntry($network, 1)]])->assertForbidden();
});

it('shows campers names and times only, and the organiser everything', function () {
    [$network, $momen, [$amira, $anas]] = safetyTrip($this);
    $this->withToken(tokenFor($anas))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [
        safetyEntry($network, 1, ['battery' => 9, 'hasData' => false, 'lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->getTimestamp()]),
    ]])->assertOk();

    $camper = $this->withToken(tokenFor($amira))->getJson("/api/v1/safety/{$network->id}/statuses")->assertOk()->json('data.0');
    $organiser = $this->withToken(tokenFor($momen))->getJson("/api/v1/safety/{$network->id}/statuses")->assertOk()->json('data.0');

    expect($camper)->toBe(['index' => 1, 'heardAt' => now()->toIso8601String(), 'via' => ['index' => 2], 'sharingOff' => false])
        ->and($organiser)->toMatchArray(['index' => 1, 'battery' => 9, 'hasData' => false, 'distanceM' => 0])
        ->and($organiser['position']['accuracyM'])->toBe(20);
});
