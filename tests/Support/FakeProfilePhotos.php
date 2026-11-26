<?php

namespace Tests\Support;

use Modules\Identity\Contracts\ProfilePhotos;

/** Profile photos for tests: ids in $verified have a verified photo, ids in $unverified one without the check. */
final class FakeProfilePhotos implements ProfilePhotos
{
    /** @var list<string> */
    public static array $verified = [];

    /** @var list<string> */
    public static array $unverified = [];

    public function ownerView(string $userId): ?array
    {
        return match (true) {
            in_array($userId, self::$verified, true) => ['url' => "https://test/{$userId}.jpg", 'status' => 'verified'],
            in_array($userId, self::$unverified, true) => ['url' => "https://test/{$userId}.jpg", 'status' => 'unverified'],
            default => null,
        };
    }

    public function publicView(string $userId): ?array
    {
        return match (true) {
            in_array($userId, self::$verified, true) => ['url' => "https://test/{$userId}.jpg", 'verified' => true],
            in_array($userId, self::$unverified, true) => ['url' => "https://test/{$userId}.jpg", 'verified' => false],
            default => null,
        };
    }
}
