<?php

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Modules\Trips\Actions\CutCorridor;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Services\TripPresenter;
use Modules\Trips\Tests\Factories\TripFactory;

beforeEach(function () {
    Storage::fake('route_corridors');
    config(['trips.routes.pmtiles_source' => 'https://build.protomaps.com/20261101.pmtiles', 'trips.routes.pmtiles_bin' => 'pmtiles']);
});

function liveRoute(): TripRoute
{
    $trip = TripFactory::new()->create(['kind' => 'hike_pro']);
    TripSeries::backfill();
    \Modules\Trips\Models\TripHike::backfill();

    return TripRoute::query()->create([
        'series_id' => $trip->fresh()->series_id, 'series_hike_id' => \Modules\Trips\Models\SeriesHike::query()->where('series_id', $trip->fresh()->series_id)->value('id'), 'organiser_id' => $trip->organiser_id, 'status' => 'live',
        'points' => [[10.13, 36.40, null], [10.13, 36.41, null], [10.14, 36.42, null]], 'meeting_points' => [],
        'length_m' => 2300, 'climb_m' => 0, 'recorded_at' => now(),
    ]);
}

it('cuts the detailed map around a live route and names it by its content', function () {
    $route = liveRoute();
    Process::fake(function ($process) {
        // The CLI writes the output path, the 3rd argument after `extract`.
        file_put_contents($process->command[3], 'PMTILES-BYTES');

        return Process::result('');
    });

    $this->artisan('routes:corridors')->assertSuccessful();

    $hash = hash('sha256', 'PMTILES-BYTES');
    expect($route->fresh()->corridor_hash)->toBe($hash)->and($route->fresh()->corridor_for)->toBe($route->id);
    Storage::disk('route_corridors')->assertExists("{$hash}.pmtiles");
    Process::assertRan(fn ($process) => $process->command[0] === 'pmtiles' && $process->command[1] === 'extract'
        && $process->command[2] === 'https://build.protomaps.com/20261101.pmtiles'
        && in_array('--minzoom=10', $process->command, true) && in_array('--maxzoom=14', $process->command, true)
        && collect($process->command)->contains(fn ($arg) => str_starts_with($arg, '--region=')));
});

it('cuts each route once', function () {
    liveRoute();
    Process::fake(function ($process) {
        file_put_contents($process->command[3], 'X');

        return Process::result('');
    });

    $this->artisan('routes:corridors');
    $this->artisan('routes:corridors');

    Process::assertRanTimes(fn ($process) => $process->command[1] === 'extract', 1);
});

it('leaves the route without a corridor when the cut fails, to try again', function () {
    $route = liveRoute();
    Process::fake(fn () => Process::result(errorOutput: 'network', exitCode: 1));

    $this->artisan('routes:corridors')->assertSuccessful();

    expect($route->fresh()->corridor_hash)->toBeNull();
});

it('buffers the line about a kilometre each side', function () {
    $region = app(CutCorridor::class)->region([[10.13, 36.40, null], [10.13, 36.41, null]]);

    $lats = collect($region['geometry']['coordinates'][0])->pluck(1);
    $lngs = collect($region['geometry']['coordinates'][0])->pluck(0);
    expect($region['type'])->toBe('Feature')
        ->and($lats->min())->toBeLessThan(36.40 - 0.0085)->and($lats->max())->toBeGreaterThan(36.41 + 0.0085)
        ->and($lngs->min())->toBeLessThan(10.13 - 0.0105)->and($lngs->max())->toBeGreaterThan(10.13 + 0.0105);
});

it('serves the corridor with the route once cut', function () {
    $route = liveRoute();
    $route->forceFill(['corridor_hash' => str_repeat('a', 64), 'corridor_for' => $route->id])->save();

    expect(app(TripPresenter::class)->routeDetail($route)['corridorUrl'])
        ->toEndWith('/media/corridors/'.str_repeat('a', 64).'.pmtiles');
});
