<?php

use Modules\Care\Models\Facility;

it('maps OpenStreetMap places to kinds and skips what cannot stabilise anyone', function () {
    $this->artisan('care:import-osm', ['file' => base_path('modules/Care/tests/fixtures/overpass.json')])->assertSuccessful();

    $byRef = Facility::query()->get()->keyBy('osm_ref');
    expect($byRef->keys()->sort()->values()->all())->toBe(['node/1', 'node/3', 'node/4', 'node/5', 'node/6', 'way/2'])
        ->and($byRef['node/1']->kind)->toBe('emergency_24h')
        ->and($byRef['node/1']->name_fr)->toBe('Hôpital régional de Jendouba')
        ->and($byRef['node/1']->phone)->toBe('+216 78 600 000')
        ->and($byRef['way/2']->kind)->toBe('hospital')
        ->and((float) $byRef['way/2']->latitude)->toBe(36.78)
        ->and($byRef['node/3']->kind)->toBe('health_centre')
        ->and($byRef['node/4']->kind)->toBe('health_centre')
        ->and($byRef['node/5']->kind)->toBe('clinic')
        ->and($byRef['node/6']->kind)->toBe('civil_protection')
        ->and($byRef['node/1']->source)->toBe('osm')
        ->and($byRef['node/1']->checked_at)->toBeNull();
});

it('updates on a new import but never overwrites a place the team checked', function () {
    $file = base_path('modules/Care/tests/fixtures/overpass.json');
    $this->artisan('care:import-osm', ['file' => $file])->assertSuccessful();
    Facility::query()->where('osm_ref', 'way/2')->update(['name_fr' => 'Hôpital de circonscription d\'Aïn Draham', 'phone' => '+216 78 655 000', 'checked_at' => now()]);
    Facility::query()->where('osm_ref', 'node/5')->update(['name_en' => 'Old name']);

    $this->artisan('care:import-osm', ['file' => $file])->assertSuccessful();

    expect(Facility::query()->where('osm_ref', 'way/2')->value('phone'))->toBe('+216 78 655 000')
        ->and(Facility::query()->count())->toBe(6);
});
