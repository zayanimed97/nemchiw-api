<?php

use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Tests\Factories\TripFactory;

it('moves each hike trip onto one hike, with its route', function () {
    $first = TripFactory::new()->create([
        'kind' => 'hike_pro', 'starts_at' => '2026-12-06 07:30:00', 'ends_at' => '2026-12-06 13:00:00',
    ]);
    $series = TripSeries::fromTrip($first);
    $first->forceFill(['series_id' => $series->id])->save();
    $second = TripFactory::new()->create([
        'organiser_id' => $first->organiser_id, 'kind' => 'hike_pro', 'series_id' => $series->id,
        'starts_at' => '2026-12-13 08:00:00', 'ends_at' => '2026-12-13 12:30:00',
    ]);
    $route = TripRoute::query()->create([
        'series_id' => $series->id, 'organiser_id' => $first->organiser_id, 'status' => TripRoute::LIVE,
        'points' => [[10.1, 36.4, null], [10.1, 36.41, null]], 'meeting_points' => [], 'length_m' => 1100,
        'climb_m' => 0, 'recorded_at' => now(),
    ]);
    $camping = TripFactory::new()->create(['kind' => 'camping']);
    $campingSeries = TripSeries::fromTrip($camping);
    $camping->forceFill(['series_id' => $campingSeries->id])->save();

    TripHike::backfill();
    TripHike::backfill(); // twice changes nothing

    $hikes = SeriesHike::query()->where('series_id', $series->id)->get();
    expect($hikes)->toHaveCount(1)
        ->and($hikes[0]->day)->toBe(1)
        ->and($hikes[0]->difficulty)->toBeNull()
        ->and($hikes[0]->starts_time)->toBe('08:30') // 07:30 UTC is 08:30 in Tunis
        ->and($hikes[0]->ends_time)->toBe('14:00');
    $dates = TripHike::query()->whereIn('trip_id', [$first->id, $second->id])->orderBy('starts_at')->get();
    expect($dates)->toHaveCount(2)
        ->and($dates[0]->starts_at->eq($first->starts_at))->toBeTrue()
        ->and($dates[1]->ends_at->eq($second->ends_at))->toBeTrue()
        ->and($dates[1]->series_hike_id)->toBe($hikes[0]->id);
    expect($route->fresh()->series_hike_id)->toBe($hikes[0]->id);
    expect(SeriesHike::query()->where('series_id', $campingSeries->id)->exists())->toBeFalse();
    expect($camping->fresh()->activities)->toBe([]);
});
