<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Models\Centre;
use Modules\Media\Contracts\PlacePhotos;
use Modules\Shared\Places\PlaceKind;

function managedCentre(): array
{
    $centre = Centre::factory()->create(['id' => 'pins-de-tabarka']);
    $hedi = tripReady();
    app(LinkManager::class)->link($centre->id, $hedi->id);
    subscribe($centre->id);

    return [$centre, $hedi, tokenFor($hedi)];
}

function cabinInput(array $overrides = []): array
{
    return array_merge([
        'name' => ['fr' => 'Cabane 4 personnes'], 'included' => ['fr' => 'Lits et matelas'], 'unit' => 'unit',
        'capacity' => 4, 'priceTnd' => 250, 'defaultAllocation' => 3, 'breakfastIncluded' => false,
    ], $overrides);
}

it('returns null for a camper', function () {
    $this->withToken(tokenFor(tripReady()))->getJson('/api/v1/me/centre')
        ->assertOk()->assertJsonPath('centre', null)->assertJsonStructure(['serverTime']);
});

it('returns the managed centre with options, extras and rules', function () {
    [, , $token] = managedCentre();
    $this->withToken($token)->postJson('/api/v1/me/centre/options', cabinInput())->assertOk();
    $this->withToken($token)->postJson('/api/v1/me/centre/extras', ['name' => ['fr' => 'Vélo'], 'priceTnd' => 15, 'per' => 'stay', 'stock' => 3])->assertOk();
    $this->withToken($token)->postJson('/api/v1/me/centre/extras', ['name' => ['fr' => 'Déjeuner'], 'priceTnd' => null, 'per' => 'night', 'stock' => null])->assertOk();
    $optionId = $this->withToken($token)->getJson('/api/v1/me/centre')->json('centre.options.0.id');
    $this->withToken($token)->postJson('/api/v1/me/centre/rules', [
        'startsOn' => '2026-11-07', 'endsOn' => '2026-11-07', 'weekdays' => null, 'optionIds' => [$optionId], 'places' => 1, 'note' => 'Ali by phone',
    ])->assertOk();

    $centre = $this->withToken($token)->getJson('/api/v1/me/centre')->assertOk()->json('centre');

    expect($centre['id'])->toBe('pins-de-tabarka')
        ->and($centre['options'][0])->toMatchArray(['unit' => 'unit', 'capacity' => 4, 'priceTnd' => 250, 'defaultAllocation' => 3])
        ->and($centre['extras'][0])->toMatchArray(['priceTnd' => 15, 'per' => 'stay', 'stock' => 3])
        ->and($centre['extras'][1])->toMatchArray(['priceTnd' => null, 'stock' => null])
        ->and($centre['allocationRules'][0])->toMatchArray(['startsOn' => '2026-11-07', 'places' => 1, 'note' => 'Ali by phone', 'optionIds' => [$optionId]])
        ->and($centre['bookable'])->toBeTrue()
        ->and($centre['bookingsOff'])->toBeFalse();
});

it('refuses edits from someone else', function () {
    managedCentre();

    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/me/centre/options', cabinInput())
        ->assertStatus(403)->assertJsonPath('code', 'not_centre_manager');
});

it('logs each changed field', function () {
    [, , $token] = managedCentre();

    $this->withToken($token)->postJson('/api/v1/me/centre/listing', [
        'checkinFrom' => '14:00', 'checkoutBy' => '12:00', 'amenities' => ['showers', 'campfireWood'],
    ])->assertOk()->assertJsonPath('centre.checkinFrom', '14:00');

    expect(DB::table('centre_edits')->pluck('field')->sort()->values()->all())->toBe(['amenities', 'checkinFrom', 'checkoutBy']);
});

it('saves the entry fee', function () {
    [, , $token] = managedCentre();

    $this->withToken($token)->postJson('/api/v1/me/centre/listing', ['entryFeeTnd' => 25])
        ->assertOk()->assertJsonPath('centre.entryFeeTnd', 25);
    $this->withToken($token)->postJson('/api/v1/me/centre/listing', ['entryFeeTnd' => -1])->assertStatus(422);
});

it('touches the centre so the feed resends it', function () {
    [$centre, , $token] = managedCentre();
    $this->travel(1)->minutes();

    $this->withToken($token)->postJson('/api/v1/me/centre/options', cabinInput())->assertOk();

    expect($centre->fresh()->updated_at->gt($centre->updated_at))->toBeTrue();
});

it('rejects a unit option without capacity', function () {
    [, , $token] = managedCentre();

    $this->withToken($token)->postJson('/api/v1/me/centre/options', cabinInput(['capacity' => null]))->assertStatus(422);
});

it('rejects unknown amenities', function () {
    [, , $token] = managedCentre();

    $this->withToken($token)->postJson('/api/v1/me/centre/listing', ['amenities' => ['jacuzzi']])->assertStatus(422);
});

it('removes an option from new requests only', function () {
    [, , $token] = managedCentre();
    $id = $this->withToken($token)->postJson('/api/v1/me/centre/options', cabinInput())->json('centre.options.0.id');

    $this->withToken($token)->postJson("/api/v1/me/centre/options/{$id}/remove")->assertOk()->assertJsonPath('centre.options', []);

    $this->assertSoftDeleted('stay_options', ['id' => $id]);
});

it('caps photos at 12', function () {
    Storage::fake('place_photos');
    [$centre, , $token] = managedCentre();
    $photos = app(PlacePhotos::class);
    for ($i = 0; $i < 12; $i++) {
        $file = UploadedFile::fake()->image("p{$i}.jpg", 20 + $i, 20);
        $photos->add(PlaceKind::CENTRE, $centre->id, (string) file_get_contents($file->getRealPath()));
    }

    $this->withToken($token)->post('/api/v1/me/centre/photos', ['photo' => UploadedFile::fake()->image('more.jpg', 40, 40)])
        ->assertStatus(422);
});
