<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;

function listedCentre(): array
{
    $centre = Centre::factory()->create(['id' => 'pins-de-tabarka', 'checkin_from' => '14:00', 'checkout_by' => '12:00', 'activities' => ['hiking'], 'own_activities' => ['Kayak tours']]);
    $hedi = tripReady();
    app(LinkManager::class)->link($centre->id, $hedi->id);
    $camping = StayOption::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Camping access'], 'included' => [], 'unit' => 'person', 'price_tnd' => 25, 'default_allocation' => 30]);
    $cabin = StayOption::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Cabin for 4'], 'included' => [], 'unit' => 'unit', 'capacity' => 4, 'price_tnd' => 250, 'default_allocation' => 3, 'position' => 1]);
    $bike = CentreExtra::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Bike'], 'price_tnd' => 15, 'per' => 'stay', 'stock' => 3]);

    return [$centre, $hedi, $camping, $cabin, $bike];
}

it('sends the listing in the feed without allocations', function () {
    [, , $camping, $cabin, $bike] = listedCentre();

    $data = $this->getJson('/api/v1/centres')->assertOk()->json('data.0');

    expect($data['bookable'])->toBeTrue()
        ->and($data['options'])->toHaveCount(2)
        ->and($data['options'][1])->toBe(['id' => $cabin->id, 'name' => ['en' => 'Cabin for 4'], 'included' => null, 'unit' => 'unit', 'capacity' => 4, 'priceTnd' => 250, 'breakfastIncluded' => false])
        ->and($data['extras'][0])->toBe(['id' => $bike->id, 'name' => ['en' => 'Bike'], 'priceTnd' => 15, 'per' => 'stay', 'limited' => true])
        ->and($data['activities'])->toBe(['hiking'])
        ->and($data['ownActivities'])->toBe(['Kayak tours'])
        ->and($data['checkinFrom'])->toBe('14:00')
        ->and($data['priceFromTnd'])->toEqual(25);
});

it('leaves deleted options out of the feed', function () {
    [, , , $cabin] = listedCentre();
    $cabin->delete();

    expect($this->getJson('/api/v1/centres')->json('data.0.options'))->toHaveCount(1);
});

it('is not bookable without a manager', function () {
    Centre::factory()->create();

    expect($this->getJson('/api/v1/centres')->json('data.0.bookable'))->toBeFalse();
});

it('is not bookable while the manager is overdue', function () {
    [, $hedi] = listedCentre();
    DB::table('billing_invoices')->insert([
        'id' => strtolower((string) Str::ulid()), 'organiser_id' => $hedi->id, 'month' => '2026-09', 'campers' => 1, 'total_millimes' => 5000,
        'status' => 'open', 'reference' => 'NMW-2026-09-AAAAAA', 'due_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect($this->getJson('/api/v1/centres')->json('data.0.bookable'))->toBeFalse();
});

it('answers what is left for the nights', function () {
    [$centre, , $camping, $cabin, $bike] = listedCentre();
    $this->travelTo(CarbonImmutable::parse('2026-11-02 09:00', 'Africa/Tunis'));

    $this->getJson("/api/v1/centres/{$centre->id}/availability?checkIn=2026-11-06&nights=2")->assertOk()
        ->assertExactJson(['options' => [$camping->id => 30, $cabin->id => 3], 'extras' => [$bike->id => 3], 'todayClosed' => false, 'bookable' => true]);
});

it('closes today at 13:00 Tunis', function () {
    [$centre] = listedCentre();
    $this->travelTo(CarbonImmutable::parse('2026-11-06 13:00:01', 'Africa/Tunis'));

    $this->getJson("/api/v1/centres/{$centre->id}/availability?checkIn=2026-11-06&nights=1")->assertOk()->assertJsonPath('todayClosed', true);
});

it('refuses more than 14 nights', function () {
    [$centre] = listedCentre();

    $this->getJson("/api/v1/centres/{$centre->id}/availability?checkIn=2026-11-06&nights=15")->assertStatus(422);
});
