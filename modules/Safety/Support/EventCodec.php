<?php

namespace Modules\Safety\Support;

use InvalidArgumentException;

/**
 * An alarm event phones swap over Bluetooth and upload, big-endian: id (8), kind (1: 1 raised,
 * 2 confirmed, 3 request, 4 take, 5 untake, 6 solved, 7 lost, 8 found, 9 path), author index (1), target index (1), ref (8:
 * the alarm's or the request's id), time (4, epoch seconds), text length (2), text (UTF-8, ≤ 450
 * bytes), then a 6-byte network MAC (HMAC-SHA256 with the network key over the bytes before it ‖
 * network id) and a 6-byte member MAC (HMAC-SHA256 with the author's own secret over the same
 * bytes, without the network id). Phones check the network MAC; the server checks both. The app,
 * Swift and Kotlin codecs share tests/fixtures/safety-event-vectors.json.
 */
final class EventCodec
{
    public const HEADER = 25;

    public const MAC = 6;

    public const TEXT_MAX_BYTES = 450;

    /** @param  array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string}  $e */
    public static function encode(array $e, string $networkKey, string $memberSecret, string $networkId): string
    {
        $text = (string) ($e['text'] ?? '');
        if (strlen($text) > self::TEXT_MAX_BYTES) {
            throw new InvalidArgumentException('Event text is over '.self::TEXT_MAX_BYTES.' bytes.');
        }
        $signed = hex2bin($e['id']).pack('CCC', $e['kind'], $e['author'], $e['target']).hex2bin($e['ref'])
            .pack('Nn', $e['at'], strlen($text)).$text;

        return $signed.self::networkMac($signed, $networkKey, $networkId).self::memberMac($signed, $memberSecret);
    }

    /**
     * @return array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string, signed: string, memberMac: string}|null
     */
    public static function decode(string $bytes, string $networkKey, string $networkId): ?array
    {
        if (strlen($bytes) < self::HEADER + 2 * self::MAC) {
            return null;
        }
        $n = unpack('n', substr($bytes, 23, 2))[1];
        if ($n > self::TEXT_MAX_BYTES || strlen($bytes) !== self::HEADER + $n + 2 * self::MAC) {
            return null;
        }
        $signed = substr($bytes, 0, self::HEADER + $n);
        if (! hash_equals(self::networkMac($signed, $networkKey, $networkId), substr($bytes, self::HEADER + $n, self::MAC))) {
            return null;
        }
        $text = substr($signed, self::HEADER);
        if ($n > 0 && ! mb_check_encoding($text, 'UTF-8')) {
            return null;
        }
        $f = unpack('Ckind/Cauthor/Ctarget', substr($bytes, 8, 3));

        return [
            'id' => bin2hex(substr($bytes, 0, 8)),
            'kind' => $f['kind'],
            'author' => $f['author'],
            'target' => $f['target'],
            'ref' => bin2hex(substr($bytes, 11, 8)),
            'at' => unpack('N', substr($bytes, 19, 4))[1],
            'text' => $n === 0 ? null : $text,
            'signed' => $signed,
            'memberMac' => substr($bytes, self::HEADER + $n + self::MAC, self::MAC),
        ];
    }

    /** @param  array{signed: string, memberMac: string}  $decoded */
    public static function memberMacValid(array $decoded, string $memberSecret): bool
    {
        return hash_equals(self::memberMac($decoded['signed'], $memberSecret), $decoded['memberMac']);
    }

    private static function networkMac(string $signed, string $key, string $networkId): string
    {
        return substr(hash_hmac('sha256', $signed.$networkId, $key, true), 0, self::MAC);
    }

    private static function memberMac(string $signed, string $secret): string
    {
        return substr(hash_hmac('sha256', $signed, $secret, true), 0, self::MAC);
    }
}
