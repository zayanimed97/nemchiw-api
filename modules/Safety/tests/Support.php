<?php

use Modules\Identity\Models\User;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Support\StatusCodec;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

/**
 * A trip whose organiser and `$campers` campers are scanned into its safety network (campers
 * at indexes 1..n in order). Returns [network, organiser, campers].
 *
 * @return array{0: SafetyNetwork, 1: User, 2: list<User>}
 */
function safetyTrip($test, int $campers = 2, array $trip = []): array
{
    $trip = TripFactory::new()->create($trip);
    $people = [];
    for ($i = 0; $i < $campers; $i++) {
        $request = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
        scan($test, $request, codeFor($request))->assertOk();
        $people[] = User::find($request->leader_id);
    }

    return [SafetyNetwork::query()->where('subject_id', $trip->id)->sole(), User::find($trip->organiser_id), $people];
}

/** One status entry, signed for the network, base64 as phones upload it. */
function safetyEntry(SafetyNetwork $network, int $index, array $status = []): string
{
    return base64_encode(StatusCodec::encode(array_merge([
        'index' => $index, 'statusAt' => now()->getTimestamp(), 'battery' => 80, 'charging' => false,
        'hasData' => false, 'sharingOff' => false, 'lat' => null, 'lng' => null, 'accuracyM' => null, 'positionAt' => null,
    ], $status), base64_decode($network->key), $network->id));
}
