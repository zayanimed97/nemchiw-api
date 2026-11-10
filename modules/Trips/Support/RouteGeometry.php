<?php

namespace Modules\Trips\Support;

/**
 * Metres on a recorded line, the same rules as the app's `features/routes/geometry.ts`. Points are
 * [lng, lat, altM|null]. Distances use a local flat projection: exact enough for a hike.
 */
final class RouteGeometry
{
    private const R = 6371000;

    /** @param array{0: float, 1: float} $a @param array{0: float, 1: float} $b */
    public static function distance(array $a, array $b): float
    {
        $dLat = deg2rad($b[1] - $a[1]);
        $dLng = deg2rad($b[0] - $a[0]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[1])) * cos(deg2rad($b[1])) * sin($dLng / 2) ** 2;

        return 2 * self::R * asin(min(1, sqrt($h)));
    }

    /** @param list<array> $points */
    public static function length(array $points): float
    {
        $total = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $total += self::distance($points[$i - 1], $points[$i]);
        }

        return $total;
    }

    /** Sum of rises, ignoring wobble under 5 m (GPS altitude is rough). @param list<array> $points */
    public static function climb(array $points): float
    {
        $climb = 0.0;
        $base = null;
        foreach ($points as $p) {
            $alt = $p[2] ?? null;
            if ($alt === null) {
                continue;
            }
            if ($base === null || $alt < $base) {
                $base = $alt;
            } elseif ($alt - $base >= 5) {
                $climb += $alt - $base;
                $base = $alt;
            }
        }

        return $climb;
    }

    /**
     * The closest point of the line to `$p`: how far it is from the line, and how far along.
     *
     * @param  list<array>  $points
     * @param  array{0: float, 1: float}  $p
     * @return array{offset: float, along: float}
     */
    public static function project(array $points, array $p): array
    {
        $best = ['offset' => INF, 'along' => 0.0];
        $walked = 0.0;
        $cos = cos(deg2rad($p[1]));
        $xy = fn (array $q) => [deg2rad($q[0] - $p[0]) * self::R * $cos, deg2rad($q[1] - $p[1]) * self::R];
        for ($i = 1; $i < count($points); $i++) {
            [$ax, $ay] = $xy($points[$i - 1]);
            [$bx, $by] = $xy($points[$i]);
            $seg = hypot($bx - $ax, $by - $ay);
            $t = $seg == 0 ? 0 : max(0, min(1, (-$ax * ($bx - $ax) - $ay * ($by - $ay)) / ($seg * $seg)));
            $offset = hypot($ax + $t * ($bx - $ax), $ay + $t * ($by - $ay));
            if ($offset < $best['offset']) {
                $best = ['offset' => $offset, 'along' => $walked + $t * $seg];
            }
            $walked += $seg;
        }

        return $best;
    }
}
