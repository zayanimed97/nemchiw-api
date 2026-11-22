<?php

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Actions\StoreStatuses;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;
use Modules\Safety\Support\EventCodec;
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

/** Store what a phone carried, as the upload endpoint would. */
function carried(SafetyNetwork $network, string $viaUserId, int $index, array $status): void
{
    app(StoreStatuses::class)($network, $viaUserId, [safetyEntry($network, $index, $status)]);
}

/** A trip running now (started yesterday, ends tomorrow) with campers whose contacts said yes. @return array{0: SafetyNetwork, 1: User, 2: list<User>} */
function runningTrip($test, int $campers = 2): array
{
    $test->travelTo(CarbonImmutable::parse('2026-10-10 09:00', 'Africa/Tunis'));
    [$network, $organiser, $people] = safetyTrip($test, $campers, [
        'starts_at' => now()->addHour(), 'ends_at' => now()->addDays(2),
    ]);
    foreach ($people as $i => $person) {
        $person->update(['emergency_contact' => ['name' => 'Mama', 'phone' => sprintf('+2169800000%d', $i)]]);
        app(LinkEmergencyContact::class)($person->id);
        SafetyRecipient::query()->whereKey(sprintf('+2169800000%d', $i))->update(['state' => 'confirmed']);
    }
    SafetyMessage::query()->delete();

    return [$network, $organiser, $people];
}

function updateText(SafetyNetwork $network, string $userId, string $locale = 'en'): string
{
    $message = app(UpdateComposer::class)->forMember(NetworkState::load($network, CarbonImmutable::now()), $userId, $locale);

    return SafetyMessage::render($message['template'], $locale, $message['params']);
}

/** One alarm event signed by the member at `$author`, base64 as phones upload it. */
function safetyEvent(SafetyNetwork $network, int $author, array $event = []): string
{
    $member = SafetyMember::query()->where(['network_id' => $network->id, 'member_index' => $author])->sole();

    return base64_encode(EventCodec::encode(array_merge([
        'id' => bin2hex(random_bytes(8)), 'kind' => 1, 'author' => $author, 'target' => 1,
        'ref' => str_repeat('0', 16), 'at' => now()->getTimestamp(), 'text' => null,
    ], $event), base64_decode($network->key), base64_decode($member->secretOrNew()), $network->id));
}

/** The outing keys from the shared vectors, so passes signed here read in the app's tests too. */
function useOutingKeys(): array
{
    $v = json_decode((string) file_get_contents(base_path('tests/fixtures/outing-crypto-vectors.json')), true);
    $raw = fn (string $s) => (string) base64_decode(strtr($s, '-_', '+/'));
    config()->set('safety.outings.signing_key', base64_encode($raw($v['serverSigningSecret'])));
    config()->set('safety.outings.sealing_key', base64_encode($raw($v['serverSealingSecret'])));

    return $v;
}
