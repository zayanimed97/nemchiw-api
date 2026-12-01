<?php

namespace Modules\Trips\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Where a meeting point is, read from the map link the organiser pasted: the coordinates in the
 * URL itself, or in the URL a short link leads to. https only, at most 5 hops, Tunisia only.
 * Null when the link doesn't say (a link to a business name, another site, a dead link).
 */
final class MeetupLocator
{
    private const MAX_HOPS = 5;

    private const PATTERNS = [
        '/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/',
        '/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/',
        '/[?&](?:q|ll|query|destination)=(-?\d+(?:\.\d+)?)(?:,|%2C)(-?\d+(?:\.\d+)?)/i',
    ];

    /** @return array{lat: float, lng: float}|null */
    public function locate(string $url): ?array
    {
        for ($hop = 0; $hop <= self::MAX_HOPS; $hop++) {
            if (! str_starts_with($url, 'https://')) {
                return null;
            }
            $google = self::isGoogle($url);
            if ($hop > 0 && ! $google) {
                return null; // a short link that leads off Google says nothing we trust
            }
            $found = self::parse($url);
            if ($found !== null) {
                return $found;
            }
            // Only Google's own links are ever fetched: nothing else reaches the network from here.
            if (! $google || $hop === self::MAX_HOPS) {
                return null;
            }
            try {
                $response = Http::withOptions(['allow_redirects' => false])->timeout(5)->get($url);
            } catch (Throwable) {
                return null;
            }
            $next = $response->header('Location');
            if (! $response->redirect() || $next === '') {
                return null;
            }
            $url = $next;
        }

        return null;
    }

    /** @return array{lat: float, lng: float}|null */
    public static function parse(string $url): ?array
    {
        $url = rawurldecode($url);
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $url, $m) === 1) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];

                return self::inTunisia($lat, $lng) ? ['lat' => $lat, 'lng' => $lng] : null;
            }
        }

        return null;
    }

    private static function isGoogle(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['maps.app.goo.gl', 'goo.gl'], true)
            || preg_match('/(^|\.)google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host) === 1;
    }

    public static function inTunisia(float $lat, float $lng): bool
    {
        return $lat >= 30.0 && $lat <= 37.7 && $lng >= 7.2 && $lng <= 11.9;
    }
}
