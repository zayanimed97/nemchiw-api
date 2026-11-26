<?php

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Actions\StoreStatuses;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Outings\OutingCrypto;
use Modules\Safety\Services\NetworkPlace;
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

/** A phone ready to join outings: its Ed25519 key, a fresh member secret and a pass signed for it. */
function outingPhone(User $user, array $pass = []): array
{
    $kp = sodium_crypto_sign_keypair();
    $p = array_merge(['adult' => true, 'gender' => $user->gender, 'expiresAt' => now()->addDays(30)->getTimestamp(), 'firstName' => (string) $user->first_name], $pass);

    return [
        'user' => $user,
        'sign' => sodium_crypto_sign_secretkey($kp),
        'secret' => random_bytes(32),
        'pass' => OutingCrypto::signPass($user->id, $p['adult'], $p['gender'], $p['expiresAt'], sodium_crypto_sign_publickey($kp), $p['firstName']),
    ];
}

/** The leader's pass key for each outing id made by outingId(): syncOuting() sends it. */
function outingLeaders(?string $id = null, ?string $key = null): ?string
{
    static $keys = [];
    if ($id !== null && $key !== null) {
        $keys[$id] = $key;
    }

    return $id === null ? null : ($keys[$id] ?? null);
}

/** A new outing id bound to `$leader`'s pass key, as the app's outingIdFor() makes it. */
function outingId(array $leader, ?int $ms = null): string
{
    $pub = sodium_crypto_sign_publickey_from_secretkey($leader['sign']);
    $ms ??= (int) floor(microtime(true) * 1000) + random_int(0, 999);
    $time = substr(pack('J', $ms), 2);
    $id = strtolower(OutingCrypto::bytesToUlid($time.substr(hash('sha256', 'nemchiw-outing'.$pub.$time, true), 0, 10)));
    outingLeaders($id, $pub);

    return $id;
}

/** payload ~ base64url(Ed25519 over networkId ‖ id ‖ kind ‖ author ‖ target ‖ ref ‖ at ‖ payload), as the app's signText(). */
function signedText(string $networkId, array $e, string $payload, string $sign): string
{
    $message = $networkId.hex2bin($e['id']).pack('CCC', $e['kind'], $e['author'], $e['target']).hex2bin($e['ref']).pack('N', $e['at']).$payload;

    return $payload.'~'.rtrim(strtr(base64_encode(sodium_crypto_sign_detached($message, $sign)), '+/', '-_'), '=');
}

/** Kind 10: the newcomer's pass, proof and sealed secret, from no index yet (all-zero member MAC). */
function joinEvent(string $networkId, string $key, array $phone, int $at, ?string $id = null): string
{
    $id ??= bin2hex(random_bytes(8));
    $serverPub = base64_decode(OutingCrypto::publicKeys()['sealing']);
    $eph = random_bytes(32);
    $ephPub = sodium_crypto_scalarmult_base($eph);
    $okm = hash_hkdf('sha256', sodium_crypto_scalarmult($eph, $serverPub), 56, 'nemchiw-seal', $ephPub.$serverPub);
    $sealed = $ephPub.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($phone['secret'], '', substr($okm, 32, 24), substr($okm, 0, 32));
    $proof = sodium_crypto_sign_detached($networkId.hex2bin($id).pack('N', $at).hash('sha256', $sealed, true), $phone['sign']);
    $text = rtrim(strtr(base64_encode(chr(strlen($phone['pass'])).$phone['pass'].$proof.$sealed), '+/', '-_'), '=');

    return base64_encode(EventCodec::encode(['id' => $id, 'kind' => 10, 'author' => 255, 'target' => 255, 'ref' => str_repeat('0', 16), 'at' => $at, 'text' => $text], $key, str_repeat("\0", 32), $networkId));
}

/** Kind 11: the leader (index 0, MAC'd with their secret, signed with their pass key) adds `$phone` at `$index`. */
function memberEvent(string $networkId, string $key, array $leader, array $phone, int $index, int $at, ?string $id = null): string
{
    $e = ['id' => $id ?? bin2hex(random_bytes(8)), 'kind' => 11, 'author' => 0, 'target' => $index, 'ref' => str_repeat('0', 16), 'at' => $at];
    $e['text'] = signedText($networkId, $e, rtrim(strtr(base64_encode($phone['pass']), '+/', '-_'), '='), $leader['sign']);

    return base64_encode(EventCodec::encode($e, $key, $leader['secret'], $networkId));
}

/** Kind 12, by `$author` (MAC'd with `$phone`'s secret, signed with its pass key, or `$signer`'s). */
function outingChange(string $networkId, string $key, array $phone, int $author, string $text, int $at, ?array $signer = null): string
{
    $e = ['id' => bin2hex(random_bytes(8)), 'kind' => 12, 'author' => $author, 'target' => $author, 'ref' => str_repeat('0', 16), 'at' => $at];
    $e['text'] = signedText($networkId, $e, $text, ($signer ?? $phone)['sign']);

    return base64_encode(EventCodec::encode($e, $key, $phone['secret'], $networkId));
}

function syncOuting($test, User $user, string $id, string $key, array $events, array $meta = [])
{
    $leaderKey = outingLeaders($id) ?? random_bytes(32);

    return $test->withToken(tokenFor($user))->postJson("/api/v1/outings/{$id}/sync", array_merge([
        'kind' => 'camp', 'name' => 'Zaghouan with the guys', 'startsAt' => now()->toIso8601String(),
        'endsAt' => now()->addDay()->toIso8601String(), 'place' => ['lat' => 36.4, 'lng' => 10.14],
        'key' => base64_encode($key), 'leaderKey' => base64_encode($leaderKey), 'events' => $events,
    ], $meta));
}

/**
 * An outing running now: Anas leads (index 0), then `$friends` friends at 1..n, each with an
 * emergency contact +2169900000<i> (the leader +21699000009) that said yes.
 *
 * @return array{0: SafetyNetwork, 1: User, 2: list<User>}
 */
function runningOuting($test, int $friends = 2): array
{
    $test->travelTo(CarbonImmutable::parse('2026-10-10 09:00', 'Africa/Tunis'));
    useOutingKeys();
    $key = random_bytes(32);
    $leader = outingPhone(tripReady(['first_name' => 'Anas', 'emergency_contact' => ['name' => 'Mama', 'phone' => '+21699000009']]));
    $id = outingId($leader);
    $t = now()->getTimestamp();
    $events = [joinEvent($id, $key, $leader, $t), memberEvent($id, $key, $leader, $leader, 0, $t + 1)];
    $people = [];
    for ($i = 1; $i <= $friends; $i++) {
        $phone = outingPhone(tripReady(['first_name' => ['Khalil', 'Sarra', 'Amine'][$i - 1] ?? "Friend$i", 'emergency_contact' => ['name' => 'Mama', 'phone' => sprintf('+2169900000%d', $i - 1)]]));
        $events[] = joinEvent($id, $key, $phone, $t + 2);
        $events[] = memberEvent($id, $key, $leader, $phone, $i, $t + 3 + $i);
        $people[] = $phone['user'];
    }
    syncOuting($test, $leader['user'], $id, $key, $events, ['name' => 'Zaghouan', 'endsAt' => now()->addDays(2)->toIso8601String()])->assertOk();
    SafetyRecipient::query()->update(['state' => 'confirmed']);
    SafetyMessage::query()->delete();

    return [SafetyNetwork::query()->findOrFail($id), $leader['user'], $people];
}

/** About 1 km of latitude, in degrees. */
const KM_LAT = 0.0089932;

function tunis(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Africa/Tunis');
}

/** Puts member `$index` `$km` north of the place, position taken at `$at` (Tunis). */
function positioned(SafetyNetwork $network, string $viaUserId, int $index, float $km, string $at): void
{
    test()->travelTo(tunis($at));
    $place = app(NetworkPlace::class)->of($network);
    carried($network, $viaUserId, $index, [
        'statusAt' => tunis($at)->getTimestamp(), 'lat' => $place['lat'] + $km * KM_LAT, 'lng' => $place['lng'],
        'accuracyM' => 10, 'positionAt' => tunis($at)->getTimestamp(),
    ]);
}
