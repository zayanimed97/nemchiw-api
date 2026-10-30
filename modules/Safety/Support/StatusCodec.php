<?php

namespace Modules\Safety\Support;

/**
 * The 24-byte status entry phones swap over Bluetooth and upload, big-endian:
 * index (1), status time (4), battery (1, 255 unknown), flags (1: charging, has data, sharing off,
 * has position), lat and lng ×1e5 (4 + 4), accuracy in 10 m (1), position age in s (2), and a
 * 6-byte MAC: HMAC-SHA256(key, the first 18 bytes ‖ network id). The app has the same codec
 * (`src/features/safety/codec.ts`); both are tested against tests/fixtures/safety-vectors.json.
 */
final class StatusCodec
{
    public const LENGTH = 24;

    private const SIGNED = 18;

    private const CHARGING = 1;

    private const HAS_DATA = 2;

    private const SHARING_OFF = 4;

    private const HAS_POSITION = 8;

    /**
     * @return array{index: int, statusAt: int, battery: ?int, charging: bool, hasData: bool, sharingOff: bool, lat: ?float, lng: ?float, accuracyM: ?int, positionAt: ?int}|null
     */
    public static function decode(string $bytes, string $key, string $networkId): ?array
    {
        if (strlen($bytes) !== self::LENGTH) {
            return null;
        }
        if (! hash_equals(self::mac(substr($bytes, 0, self::SIGNED), $key, $networkId), substr($bytes, self::SIGNED))) {
            return null;
        }
        /** @var array{index: int, at: int, battery: int, flags: int, lat: int, lng: int, acc: int, age: int} $f */
        $f = unpack('Cindex/Nat/Cbattery/Cflags/Nlat/Nlng/Cacc/nage', $bytes);
        $hasPosition = ($f['flags'] & self::HAS_POSITION) !== 0;

        return [
            'index' => $f['index'],
            'statusAt' => $f['at'],
            'battery' => $f['battery'] === 255 ? null : $f['battery'],
            'charging' => ($f['flags'] & self::CHARGING) !== 0,
            'hasData' => ($f['flags'] & self::HAS_DATA) !== 0,
            'sharingOff' => ($f['flags'] & self::SHARING_OFF) !== 0,
            'lat' => $hasPosition ? self::signed($f['lat']) / 100000 : null,
            'lng' => $hasPosition ? self::signed($f['lng']) / 100000 : null,
            'accuracyM' => $hasPosition ? $f['acc'] * 10 : null,
            'positionAt' => $hasPosition ? $f['at'] - $f['age'] : null,
        ];
    }

    /** @param  array{index: int, statusAt: int, battery: ?int, charging: bool, hasData: bool, sharingOff: bool, lat: ?float, lng: ?float, accuracyM: ?int, positionAt: ?int}  $s */
    public static function encode(array $s, string $key, string $networkId): string
    {
        $hasPosition = $s['lat'] !== null && $s['lng'] !== null;
        $flags = ($s['charging'] ? self::CHARGING : 0) | ($s['hasData'] ? self::HAS_DATA : 0)
            | ($s['sharingOff'] ? self::SHARING_OFF : 0) | ($hasPosition ? self::HAS_POSITION : 0);
        $signed = pack(
            'CNCCNNCn',
            $s['index'],
            $s['statusAt'],
            $s['battery'] ?? 255,
            $flags,
            $hasPosition ? ((int) round($s['lat'] * 100000)) & 0xFFFFFFFF : 0,
            $hasPosition ? ((int) round($s['lng'] * 100000)) & 0xFFFFFFFF : 0,
            $hasPosition ? min(255, (int) ceil(($s['accuracyM'] ?? 0) / 10)) : 0,
            $hasPosition ? max(0, min(65535, $s['statusAt'] - ($s['positionAt'] ?? $s['statusAt']))) : 0,
        );

        return $signed.self::mac($signed, $key, $networkId);
    }

    /** The network's own BLE service UUID, so phones only find phones of their trip. */
    public static function serviceUuid(string $key): string
    {
        $b = substr(hash_hmac('sha256', 'nemchiw-safety-service', $key, true), 0, 16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $hex = strtoupper(bin2hex($b));

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }

    private static function mac(string $signed, string $key, string $networkId): string
    {
        return substr(hash_hmac('sha256', $signed.$networkId, $key, true), 0, 6);
    }

    private static function signed(int $u32): int
    {
        return $u32 >= 0x80000000 ? $u32 - 0x100000000 : $u32;
    }
}
