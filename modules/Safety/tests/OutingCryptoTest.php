<?php

use Modules\Safety\Outings\OutingCrypto;

function outingVectors(): array
{
    return json_decode((string) file_get_contents(base_path('tests/fixtures/outing-crypto-vectors.json')), true);
}

function b64u(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/'));
}

beforeEach(function () {
    $v = outingVectors();
    // Sodium keeps the Ed25519 secret as seed ‖ public key; the vectors hold the 32-byte seed.
    config()->set('safety.outings.signing_key', base64_encode(b64u($v['serverSigningSecret'])));
    config()->set('safety.outings.sealing_key', base64_encode(b64u($v['serverSealingSecret'])));
});

it('reads the pass the app signed with the same server key', function () {
    $v = outingVectors();
    $pass = OutingCrypto::readPass(b64u($v['pass']));

    expect($pass)->toMatchArray([
        'userId' => $v['passBody']['userId'], 'adult' => true, 'gender' => 'female',
        'expiresAt' => $v['passBody']['expiresAt'], 'firstName' => $v['passBody']['firstName'],
    ])->and($pass['publicKey'])->toBe(b64u($v['passBody']['publicKey']));
});

it('signs the same pass bytes as the app', function () {
    $v = outingVectors();
    $body = $v['passBody'];
    $signed = OutingCrypto::signPass($body['userId'], $body['adult'], $body['gender'], $body['expiresAt'], b64u($body['publicKey']), $body['firstName']);

    expect($signed)->toBe(b64u($v['pass']));
});

it('checks the proof, opens the sealed secret and reads the join text', function () {
    $v = outingVectors();
    $join = OutingCrypto::readJoinText($v['joinText']);

    expect($join)->not->toBeNull()
        ->and($join['pass'])->toBe(b64u($v['pass']))
        ->and(OutingCrypto::proofValid($v['networkId'], $v['eventId'], $v['at'], $join['sealed'], $join['proof'], b64u($v['passBody']['publicKey'])))->toBeTrue()
        ->and(OutingCrypto::proofValid($v['networkId'], $v['eventId'], $v['at'] + 1, $join['sealed'], $join['proof'], b64u($v['passBody']['publicKey'])))->toBeFalse()
        ->and(OutingCrypto::proofValid($v['networkId'], $v['eventId'], $v['at'], str_repeat('x', 80), $join['proof'], b64u($v['passBody']['publicKey'])))->toBeFalse()
        ->and(OutingCrypto::unseal($join['sealed']))->toBe(b64u($v['memberSecret']));
});

it('refuses a flipped byte anywhere', function () {
    $v = outingVectors();
    $pass = b64u($v['pass']);
    $pass[5] = chr(ord($pass[5]) ^ 1);
    $sealed = b64u($v['sealed']);
    $sealed[40] = chr(ord($sealed[40]) ^ 1);

    expect(OutingCrypto::readPass($pass))->toBeNull()
        ->and(OutingCrypto::unseal($sealed))->toBeNull()
        ->and(OutingCrypto::readJoinText('not base64url!'))->toBeNull()
        ->and(OutingCrypto::readJoinText(substr($v['joinText'], 0, 40)))->toBeNull();
});

it('gives the public halves the phones cache with their pass', function () {
    $v = outingVectors();

    expect(OutingCrypto::publicKeys())->toBe([
        'signing' => base64_encode(b64u($v['serverSigningPublic'])),
        'sealing' => base64_encode(b64u($v['serverSealingPublic'])),
    ]);
});

it('reads a signed text only with the signer\'s key, and binds the id to the leader', function () {
    $v = outingVectors();
    $key = b64u($v['passBody']['publicKey']);
    $h = $v['signedHead'];

    expect(OutingCrypto::signedPayload($h, $v['signedText'], $key))->toBe($v['signedPayload'])
        ->and(OutingCrypto::signedPayload(array_merge($h, ['target' => 4]), $v['signedText'], $key))->toBeNull()
        ->and(OutingCrypto::signedPayload($h, $v['signedText'], str_repeat('k', 32)))->toBeNull()
        ->and(OutingCrypto::outingIdMatches($v['outingId'], $key))->toBeTrue()
        ->and(OutingCrypto::outingIdMatches($v['outingId'], str_repeat('k', 32)))->toBeFalse();
});
