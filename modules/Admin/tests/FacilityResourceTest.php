<?php

use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Facilities\Pages\ListFacilities;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Care\Models\Facility;

it('lists facilities and marks one checked, logged', function () {
    $admin = Admin::factory()->create();
    $this->actingAs($admin, 'admin');
    $facility = Facility::query()->create(['name_fr' => 'Centre de santé de base Tamerza', 'kind' => 'health_centre', 'latitude' => 34.3, 'longitude' => 7.95, 'source' => 'osm', 'status' => 'live']);

    Livewire::test(ListFacilities::class)
        ->assertCanSeeTableRecords([$facility])
        ->callTableAction('markChecked', $facility);

    $facility->refresh();
    expect($facility->checked_at)->not->toBeNull()
        ->and($facility->checked_by)->toBe($admin->id)
        ->and(AdminAction::query()->where(['target_kind' => 'facility', 'target_id' => $facility->id])->exists())->toBeTrue();
});
