<?php

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Routes\Pages\ListRoutes;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Tests\Factories\TripFactory;

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

function pendingRoute(): TripRoute
{
    $trip = TripFactory::new()->create(['kind' => 'hike_community', 'price_tnd' => null]);
    TripSeries::backfill();
    \Modules\Trips\Models\TripHike::backfill();
    $trip->refresh();

    return TripRoute::query()->create([
        'series_id' => $trip->series_id, 'series_hike_id' => \Modules\Trips\Models\SeriesHike::query()->where('series_id', $trip->series_id)->value('id'), 'organiser_id' => $trip->organiser_id, 'status' => 'pending',
        'points' => [[10.13, 36.40, null], [10.13, 36.4045, null]], 'meeting_points' => [],
        'length_m' => 500, 'climb_m' => 0, 'recorded_at' => now(),
    ]);
}

it('lists pending routes and makes one live', function () {
    $route = pendingRoute();

    Livewire::test(ListRoutes::class)
        ->assertCanSeeTableRecords([$route])
        ->callAction(TestAction::make('approve')->table($route));

    expect($route->fresh()->status)->toBe('live')
        ->and($route->fresh()->reviewed_by)->toBe($this->admin->id)
        ->and(AdminAction::query()->where('action', 'route_approved')->where('target_id', $route->id)->exists())->toBeTrue();
});

it('rejects a route', function () {
    $route = pendingRoute();

    Livewire::test(ListRoutes::class)->callAction(TestAction::make('reject')->table($route));

    expect($route->fresh()->status)->toBe('rejected');
});
