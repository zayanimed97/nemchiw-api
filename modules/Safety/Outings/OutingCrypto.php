<?php

namespace Modules\Safety\Outings;

use SodiumException;

/**
 * Outings (S.4) prove who joins with no signal. Same layouts as the app's
 * src/features/outings/crypto.ts, both tested against tests/fixtures/outing-crypto-vectors.json.
 *
 * Pass v1: version(1) | userId(16) | flags(1: bit0 adult, bits1-2 gender 1 male 2 female) |
 * expires(4) | publicKey(32) | nameLen(1) | name(≤ 40 bytes) | Ed25519 signature(64) by the server.
 * A join request's text: base64url(passLen(1) | pass | proof(64) | sealed(80)).
 */
final class OutingCrypto
{
    private const VERSION = 1;

    private const NAME_MAX = 40;

    private const SIG = 64;

    private const SEALED = 80;

    private const CROCKFORD = '0123456789abcdefghjkmnpqrstvwxyz';

    public static function signPass(string $userId, bool $adult, ?string $gender, int $expiresAt, string $publicKey, string $firstName): string
    {
        $name = self::cutName($firstName);
        $flags = ($adult ? 1 : 0) | (($gender === 'male' ? 1 : ($gender === 'female' ? 2 : 0)) << 1);
        $body = chr(self::VERSION).self::ulidToBytes($userId).chr($flags).pack('N', $expiresAt).$publicKey.chr(strlen($name)).$name;

        return $body.sodium_crypto_sign_detached($body, self::signingSecret());
    }

    /** @return array{userId: string, adult: bool, gender: ?string, expiresAt: int, publicKey: string, firstName: string}|null */
    public static function readPass(string $bytes): ?array
    {
        if (strlen($bytes) < 55 + self::SIG || ord($bytes[0]) !== self::VERSION) {
            return null;
        }
        $n = ord($bytes[54]);
        if ($n > self::NAME_MAX || strlen($bytes) !== 55 + $n + self::SIG) {
            return null;
        }
        $body = substr($bytes, 0, 55 + $n);
        if (! self::verify(substr($bytes, 55 + $n), $body, self::publicSigning())) {
            return null;
        }
        $name = substr($bytes, 55, $n);
        $g = (ord($bytes[17]) >> 1) & 3;
        if (! mb_check_encoding($name, 'UTF-8') || $g === 3) {
            return null;
        }

        return [
            'userId' => self::bytesToUlid(substr($bytes, 1, 16)),
            'adult' => (ord($bytes[17]) & 1) === 1,
            'gender' => [0 => null, 1 => 'male', 2 => 'female'][$g],
            'expiresAt' => unpack('N', substr($bytes, 18, 4))[1],
            'publicKey' => substr($bytes, 22, 32),
            'firstName' => $name,
        ];
    }

    /** The proof signs networkId ‖ eventId ‖ at ‖ sha256(sealed): it covers the secret it carries. */
    public static function proofValid(string $networkId, string $eventId, int $at, string $sealed, string $proof, string $publicKey): bool
    {
        return self::verify($proof, $networkId.hex2bin($eventId).pack('N', $at).hash('sha256', $sealed, true), $publicKey);
    }

    /**
     * The payload of a member (11), outing changed (12) or care (13) text when it is signed by
     * `$publicKey` for exactly this event; else null. Text = payload ~ base64url(signature).
     *
     * @param  array{networkId: string, id: string, kind: int, author: int, target: int, ref: string, at: int}  $h
     */
    public static function signedPayload(array $h, string $text, string $publicKey): ?string
    {
        $cut = strrpos($text, '~');
        if ($cut === false || strlen($text) - $cut !== 87) {
            return null;
        }
        $payload = substr($text, 0, $cut);
        $sig = base64_decode(strtr(substr($text, $cut + 1), '-_', '+/'), true);
        $message = $h['networkId'].hex2bin($h['id']).pack('CCC', $h['kind'], $h['author'], $h['target']).hex2bin($h['ref']).pack('N', $h['at']).$payload;

        return $sig !== false && self::verify($sig, $message, $publicKey) ? $payload : null;
    }

    /**
     * The fields a signed text covers, from a decoded event.
     *
     * @return array{networkId: string, id: string, kind: int, author: int, target: int, ref: string, at: int}
     */
    public static function head(string $networkId, array $e): array
    {
        return ['networkId' => $networkId, 'id' => $e['id'], 'kind' => $e['kind'], 'author' => $e['author'], 'target' => $e['target'], 'ref' => $e['ref'], 'at' => $e['at']];
    }

    /** The outing id's last 80 bits are sha256('nemchiw-outing' ‖ leader key ‖ its time): only that leader can create it. */
    public static function outingIdMatches(string $id, string $leaderKey): bool
    {
        if (! preg_match('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/', $id) || strlen($leaderKey) !== 32) {
            return false;
        }
        $b = self::ulidToBytes($id);

        return hash_equals(substr(hash('sha256', 'nemchiw-outing'.$leaderKey.substr($b, 0, 6), true), 0, 10), substr($b, 6));
    }

    /** The member secret a join request sealed for the server; null when it doesn't open. */
    public static function unseal(string $sealed): ?string
    {
        if (strlen($sealed) !== self::SEALED) {
            return null;
        }
        $eph = substr($sealed, 0, 32);
        $secret = self::sealingSecret();
        $pub = sodium_crypto_scalarmult_base($secret);
        try {
            $okm = hash_hkdf('sha256', sodium_crypto_scalarmult($secret, $eph), 56, 'nemchiw-seal', $eph.$pub);
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, 32), '', substr($okm, 32, 24), substr($okm, 0, 32));
        } catch (SodiumException) {
            return null;
        }

        return $plain === false ? null : $plain;
    }

    /** @return array{pass: string, proof: string, sealed: string}|null */
    public static function readJoinText(string $text): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $text)) {
            return null;
        }
        $b = base64_decode(strtr($text, '-_', '+/'), true);
        if ($b === false || $b === '') {
            return null;
        }
        $n = ord($b[0]);
        if (strlen($b) !== 1 + $n + self::SIG + self::SEALED) {
            return null;
        }

        return ['pass' => substr($b, 1, $n), 'proof' => substr($b, 1 + $n, self::SIG), 'sealed' => substr($b, 1 + $n + self::SIG)];
    }

    /** @return array{signing: string, sealing: string} base64, served with every pass */
    public static function publicKeys(): array
    {
        return ['signing' => base64_encode(self::publicSigning()), 'sealing' => base64_encode(sodium_crypto_scalarmult_base(self::sealingSecret()))];
    }

    /** @return array{signing: string, sealing: string} new secrets, base64, for the env */
    public static function newKeys(): array
    {
        return ['signing' => base64_encode(random_bytes(32)), 'sealing' => base64_encode(random_bytes(32))];
    }

    /** 26 Crockford characters (130 bits, the top 2 always zero) to 16 bytes, by bits: no GMP needed. */
    public static function ulidToBytes(string $id): string
    {
        $bits = '';
        foreach (str_split(strtolower($id)) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::CROCKFORD, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split(substr($bits, 2), 8) as $byte) {
            $out .= chr(bindec($byte));
        }

        return $out;
    }

    public static function bytesToUlid(string $bytes): string
    {
        $bits = '00';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::CROCKFORD[bindec($chunk)];
        }

        return $out;
    }

    private static function cutName(string $name): string
    {
        $out = '';
        foreach (mb_str_split($name) as $ch) {
            if (strlen($out.$ch) > self::NAME_MAX) {
                break;
            }
            $out .= $ch;
        }

        return $out;
    }

    private static function verify(string $sig, string $message, string $publicKey): bool
    {
        try {
            return strlen($sig) === self::SIG && strlen($publicKey) === 32 && sodium_crypto_sign_verify_detached($sig, $message, $publicKey);
        } catch (SodiumException) {
            return false;
        }
    }

    private static function signingSecret(): string
    {
        return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair(self::configKey('signing_key')));
    }

    private static function publicSigning(): string
    {
        return sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair(self::configKey('signing_key')));
    }

    private static function sealingSecret(): string
    {
        return self::configKey('sealing_key');
    }

    private static function configKey(string $name): string
    {
        $key = base64_decode((string) config("safety.outings.$name"), true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('OUTINGS_'.strtoupper($name).' is missing: run php artisan outings:keys');
        }

        return $key;
    }
}
