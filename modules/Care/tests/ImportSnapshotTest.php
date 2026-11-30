<?php

use Modules\Care\Models\Facility;

it('seeds an empty server from the snapshot the app bundles, keeping the ids, and refuses a server that has facilities', function () {
    $path = tempnam(sys_get_temp_dir(), 'care');
    file_put_contents($path, json_encode(['version' => 1, 'data' => [
        ['id' => '01m6p7t049ezd4ap3hkbyr6ycm', 'name' => ['ar' => 'مصحة الزيتونة', 'fr' => 'Polyclinique Zitouna', 'en' => null],
            'kind' => 'clinic', 'latitude' => 34.74, 'longitude' => 10.76, 'phone' => null, 'governorate' => null, 'checked' => false],
        ['id' => '01m6p7t049ezd4ap3hkbyr6ycn', 'name' => ['ar' => null, 'fr' => 'Hôpital Habib Thameur', 'en' => null],
            'kind' => 'emergency_24h', 'latitude' => 36.79, 'longitude' => 10.17, 'phone' => '+21671000000', 'governorate' => 'tunis', 'checked' => true],
    ]]));

    $this->artisan('care:import-snapshot', ['file' => $path])->assertSuccessful();

    expect(Facility::query()->count())->toBe(2)
        ->and(Facility::query()->findOrFail('01m6p7t049ezd4ap3hkbyr6ycn'))
        ->name_fr->toBe('Hôpital Habib Thameur')->status->toBe('live')->checked_at->not->toBeNull();
    $this->artisan('care:import-snapshot', ['file' => $path])->assertFailed();
});
