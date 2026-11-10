<?php

namespace Modules\Trips\Actions;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Modules\Trips\Models\TripRoute;

/**
 * Cuts the detailed map (z10–14) around a live route with the `pmtiles` CLI, so hikers have
 * paths and terrain offline along it. The region is the convex hull of the line with every point
 * pushed out by `corridor_m` in eight directions: at least the corridor, a little more on bends.
 * A failed cut leaves the route as it was; the next run tries again.
 */
final class CutCorridor
{
    public function __invoke(TripRoute $route): bool
    {
        $source = config('trips.routes.pmtiles_source');
        if (! $source) {
            return false;
        }
        $dir = sys_get_temp_dir().'/nemchiw-corridor-'.$route->id;
        @mkdir($dir);
        $regionPath = "{$dir}/region.geojson";
        $outPath = "{$dir}/out.pmtiles";
        file_put_contents($regionPath, json_encode($this->region($route->points)));
        $result = Process::timeout(600)->run([
            config('trips.routes.pmtiles_bin'), 'extract', $source, $outPath,
            "--region={$regionPath}", '--minzoom=10', '--maxzoom=14',
        ]);
        if ($result->failed() || ! is_file($outPath)) {
            Log::warning('Corridor cut failed', ['route' => $route->id, 'error' => $result->errorOutput()]);
            @unlink($regionPath);

            return false;
        }
        $bytes = file_get_contents($outPath);
        $hash = hash('sha256', $bytes);
        Storage::disk('route_corridors')->put("{$hash}.pmtiles", $bytes);
        @unlink($outPath);
        @unlink($regionPath);
        @rmdir($dir);
        $route->forceFill(['corridor_hash' => $hash, 'corridor_for' => $route->id])->save();

        return true;
    }

    /** @param list<array> $points @return array{type: string, properties: array, geometry: array{type: string, coordinates: list<list<array{0: float, 1: float}>>}} */
    public function region(array $points): array
    {
        $m = (float) config('trips.routes.corridor_m');
        $pushed = [];
        foreach ($points as $p) {
            $dLat = $m / 111195;
            $dLng = $m / (111195 * cos(deg2rad($p[1])));
            for ($k = 0; $k < 8; $k++) {
                $a = $k * M_PI / 4;
                $pushed[] = [round($p[0] + $dLng * cos($a), 6), round($p[1] + $dLat * sin($a), 6)];
            }
        }
        $ring = $this->hull($pushed);
        $ring[] = $ring[0];

        return ['type' => 'Feature', 'properties' => new \stdClass, 'geometry' => ['type' => 'Polygon', 'coordinates' => [$ring]]];
    }

    /** Andrew's monotone chain, counter-clockwise. @param list<array{0: float, 1: float}> $pts */
    private function hull(array $pts): array
    {
        usort($pts, fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $cross = fn ($o, $a, $b) => ($a[0] - $o[0]) * ($b[1] - $o[1]) - ($a[1] - $o[1]) * ($b[0] - $o[0]);
        $lower = [];
        foreach ($pts as $p) {
            while (count($lower) >= 2 && $cross($lower[count($lower) - 2], $lower[count($lower) - 1], $p) <= 0) {
                array_pop($lower);
            }
            $lower[] = $p;
        }
        $upper = [];
        foreach (array_reverse($pts) as $p) {
            while (count($upper) >= 2 && $cross($upper[count($upper) - 2], $upper[count($upper) - 1], $p) <= 0) {
                array_pop($upper);
            }
            $upper[] = $p;
        }
        array_pop($lower);
        array_pop($upper);

        return array_merge($lower, $upper);
    }
}
