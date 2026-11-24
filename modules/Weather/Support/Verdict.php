<?php

namespace Modules\Weather\Support;

/**
 * The app's `computeVerdict` (src/features/weather/verdict.ts), line for line. Both are tested
 * against tests/fixtures/verdict-cases.json: change one, change both.
 */
final class Verdict
{
    public const THRESHOLDS = [
        'rain' => ['avoidChance' => 70, 'avoidMm' => 5, 'riskyChance' => 40, 'riskyMm' => 1],
        'gusts' => ['avoid' => 55, 'risky' => 35],
        'nightCold' => ['avoid' => 2, 'risky' => 7],
        'heat' => ['avoid' => 40, 'risky' => 35],
        'hiking' => ['gusts' => ['avoid' => 50, 'risky' => 35], 'heat' => ['avoid' => 38, 'risky' => 32]],
    ];

    public static function profileFor(string $placeKind): string
    {
        return $placeKind === 'trail' ? 'hiking' : 'camping';
    }

    /**
     * @param  array{weatherCode: int|float, tempMax: int|float, nightMin: int|float, precipSum: int|float, precipProbability: int|float, gustMax: int|float}  $f
     * @return array{level: string, reasons: list<array<string, mixed>>}
     */
    public static function compute(array $f, string $profile = 'camping'): array
    {
        $t = self::THRESHOLDS;
        $gusts = $profile === 'hiking' ? $t['hiking']['gusts'] : $t['gusts'];
        $heat = $profile === 'hiking' ? $t['hiking']['heat'] : $t['heat'];
        $reasons = [];

        if ($f['weatherCode'] >= 95 && $f['weatherCode'] <= 99) {
            $reasons[] = ['kind' => 'storm', 'level' => 'avoid'];
        }

        $chance = self::round($f['precipProbability']);
        $mm = self::round($f['precipSum'] * 10) / 10;
        $mm = $mm == (int) $mm ? (int) $mm : $mm;
        if ($chance >= $t['rain']['avoidChance'] && $f['precipSum'] >= $t['rain']['avoidMm']) {
            $reasons[] = ['kind' => 'rain', 'level' => 'avoid', 'chance' => $chance, 'mm' => $mm];
        } elseif ($chance >= $t['rain']['riskyChance'] || $f['precipSum'] >= $t['rain']['riskyMm']) {
            $reasons[] = ['kind' => 'rain', 'level' => 'risky', 'chance' => $chance, 'mm' => $mm];
        }

        $speed = self::round($f['gustMax']);
        if ($speed >= $gusts['avoid']) {
            $reasons[] = ['kind' => 'gusts', 'level' => 'avoid', 'speed' => $speed];
        } elseif ($speed >= $gusts['risky']) {
            $reasons[] = ['kind' => 'gusts', 'level' => 'risky', 'speed' => $speed];
        }

        if ($profile === 'camping') {
            $night = self::round($f['nightMin']);
            if ($night <= $t['nightCold']['avoid']) {
                $reasons[] = ['kind' => 'nightCold', 'level' => 'avoid', 'temp' => $night];
            } elseif ($night <= $t['nightCold']['risky']) {
                $reasons[] = ['kind' => 'nightCold', 'level' => 'risky', 'temp' => $night];
            }
        }

        $day = self::round($f['tempMax']);
        if ($day >= $heat['avoid']) {
            $reasons[] = ['kind' => 'heat', 'level' => 'avoid', 'temp' => $day];
        } elseif ($day >= $heat['risky']) {
            $reasons[] = ['kind' => 'heat', 'level' => 'risky', 'temp' => $day];
        }

        // Most severe first (stable, like Array.prototype.sort).
        usort($reasons, fn (array $a, array $b) => $a['level'] === $b['level'] ? 0 : ($a['level'] === 'avoid' ? -1 : 1));
        $avoid = array_filter($reasons, fn (array $r) => $r['level'] === 'avoid') !== [];

        return ['level' => $avoid ? 'avoid' : ($reasons === [] ? 'good' : 'risky'), 'reasons' => $reasons];
    }

    /** JavaScript's Math.round: halves go up, also for negatives (-2.5 → -2). */
    private static function round(int|float $x): int
    {
        return (int) floor($x + 0.5);
    }
}
