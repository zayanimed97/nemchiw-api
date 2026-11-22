<?php

use Modules\Safety\Outings\OutingCrypto;

beforeEach(fn () => useOutingKeys());

function passFor($test, $user, ?string $publicKey = null)
{
    $publicKey ??= base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

    return $test->withToken(tokenFor($user))->getJson('/api/v1/me/identity-pass?publicKey='.urlencode($publicKey));
}

it('signs a pass the outing code reads back, with the public keys and a 30-day expiry', function () {
    $user = tripReady(['first_name' => 'Amira', 'gender' => 'female']);
    $key = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
    $res = passFor($this, $user, base64_encode($key))->assertOk();

    $pass = OutingCrypto::readPass(base64_decode($res->json('pass')));
    expect($pass)->toMatchArray(['userId' => $user->id, 'adult' => true, 'gender' => 'female', 'firstName' => 'Amira'])
        ->and($pass['publicKey'])->toBe($key)
        ->and($pass['expiresAt'])->toBe(now()->addDays(30)->getTimestamp())
        ->and($res->json('signingKey'))->toBe(OutingCrypto::publicKeys()['signing'])
        ->and($res->json('sealingKey'))->toBe(OutingCrypto::publicKeys()['sealing'])
        ->and($res->json('expiresAt'))->toBe(now()->addDays(30)->toIso8601String());
});

it('says not adult with no birth date, or under 18', function () {
    $none = tripReady(['birth_date' => null]);
    $young = tripReady(['birth_date' => now()->subYears(17)->toDateString()]);

    expect(OutingCrypto::readPass(base64_decode(passFor($this, $none)->json('pass')))['adult'])->toBeFalse()
        ->and(OutingCrypto::readPass(base64_decode(passFor($this, $young)->json('pass')))['adult'])->toBeFalse();
});

it('needs a 32-byte public key', function () {
    passFor($this, tripReady(), base64_encode('short'))->assertStatus(422);
    $this->withToken(tokenFor(tripReady()))->getJson('/api/v1/me/identity-pass')->assertStatus(422);
});

it('refuses a banned account', function () {
    $user = tripReady();
    $token = tokenFor($user);
    $user->forceFill(['banned_at' => now()])->save();

    $this->withToken($token)->getJson('/api/v1/me/identity-pass?publicKey='.urlencode(base64_encode(str_repeat('a', 32))))
        ->assertStatus(403)->assertJsonPath('code', 'banned');
});
