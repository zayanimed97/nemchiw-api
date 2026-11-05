<?php

use Modules\Care\Models\Facility;

function facility(array $attrs = []): Facility
{
    return Facility::query()->create(array_merge([
        'name_fr' => 'Hôpital régional de Jendouba', 'name_ar' => 'المستشفى الجهوي بجندوبة', 'kind' => 'emergency_24h',
        'latitude' => 36.501, 'longitude' => 8.78, 'phone' => '+216 78 600 000', 'governorate' => 'jendouba', 'source' => 'team', 'status' => 'live',
    ], $attrs));
}

it('sends every live facility on a first sync', function () {
    $live = facility(['checked_at' => now()]);
    facility(['status' => 'hidden']);
    facility()->delete();

    $res = $this->getJson('/api/v1/facilities')->assertOk();

    expect($res->json('full'))->toBeTrue()
        ->and($res->json('data'))->toBe([[
            'id' => $live->id, 'name' => ['ar' => 'المستشفى الجهوي بجندوبة', 'fr' => 'Hôpital régional de Jendouba', 'en' => null],
            'kind' => 'emergency_24h', 'latitude' => 36.501, 'longitude' => 8.78, 'phone' => '+216 78 600 000',
            'governorate' => 'jendouba', 'checked' => true,
        ]]);
});

it('sends changes and removals after a cursor', function () {
    $this->travelTo('2026-11-05 10:00:00');
    $kept = facility();
    $gone = facility();
    $cursor = now()->addSecond()->toIso8601String();
    $this->travelTo('2026-11-05 11:00:00');
    $kept->update(['phone' => '+216 78 600 001']);
    $gone->delete();

    $res = $this->getJson('/api/v1/facilities?updatedSince='.urlencode($cursor))->assertOk();

    expect($res->json('full'))->toBeFalse()
        ->and(collect($res->json('data'))->pluck('id')->all())->toBe([$kept->id])
        ->and($res->json('removed'))->toBe([$gone->id]);
});

it('exports the snapshot the app bundles', function () {
    facility();
    $path = storage_path('framework/testing/facilities.json');

    $this->artisan('care:export', ['path' => $path])->assertSuccessful();

    $snapshot = json_decode((string) file_get_contents($path), true);
    expect($snapshot['version'])->toBeInt()
        ->and($snapshot['data'])->toHaveCount(1)
        ->and($snapshot['data'][0]['kind'])->toBe('emergency_24h');
});
