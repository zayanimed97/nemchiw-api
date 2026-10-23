<?php

use Carbon\CarbonImmutable;
use Modules\Centres\Contracts\HeldPlaces;
use Modules\Centres\Models\AllocationRule;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Centres\Services\Availability;

function stayCentre(): array
{
    $centre = Centre::factory()->create();
    $cabin = StayOption::query()->create([
        'centre_id' => $centre->id, 'name' => ['en' => 'Cabin for 4'], 'included' => [], 'unit' => 'unit',
        'capacity' => 4, 'price_tnd' => 250, 'default_allocation' => 3,
    ]);
    $camping = StayOption::query()->create([
        'centre_id' => $centre->id, 'name' => ['en' => 'Camping access'], 'included' => [], 'unit' => 'person',
        'price_tnd' => 25, 'default_allocation' => 30,
    ]);

    return [$centre, $cabin, $camping];
}

function fakeHeld(array $held): void
{
    app()->instance(HeldPlaces::class, new class($held) implements HeldPlaces
    {
        public function __construct(private array $held) {}

        public function held(string $centreId, CarbonImmutable $from, CarbonImmutable $to): array
        {
            return $this->held;
        }
    });
}

function rule(string $centreId, string $from, string $to, int $places, ?array $options = null, ?array $weekdays = null, string $at = '2026-11-01 10:00:00'): void
{
    $rule = new AllocationRule(['centre_id' => $centreId, 'starts_on' => $from, 'ends_on' => $to, 'places' => $places, 'option_ids' => $options, 'weekdays' => $weekdays]);
    $rule->created_at = CarbonImmutable::parse($at);
    $rule->save();
}

it('uses the default without rules', function () {
    [$centre, $cabin] = stayCentre();

    expect(app(Availability::class)->allocation($centre->id, $cabin->id, CarbonImmutable::parse('2026-11-06')))->toBe(3);
});

it('lets the newest rule win', function () {
    [$centre, $cabin] = stayCentre();
    rule($centre->id, '2026-11-07', '2026-11-07', 10, at: '2026-11-01 10:00:00');
    rule($centre->id, '2026-11-07', '2026-11-07', 4, [$cabin->id], at: '2026-11-02 10:00:00');

    expect(app(Availability::class)->allocation($centre->id, $cabin->id, CarbonImmutable::parse('2026-11-07')))->toBe(4);
});

it('applies weekday rules only on those days', function () {
    [$centre, , $camping] = stayCentre();
    rule($centre->id, '2026-11-01', '2026-11-30', 10, [$camping->id], [5, 6]);
    $availability = app(Availability::class);

    expect($availability->allocation($centre->id, $camping->id, CarbonImmutable::parse('2026-11-06')))->toBe(10) // Friday
        ->and($availability->allocation($centre->id, $camping->id, CarbonImmutable::parse('2026-11-05')))->toBe(30); // Thursday
});

it('takes the tightest night', function () {
    [$centre, $cabin] = stayCentre();
    rule($centre->id, '2026-11-07', '2026-11-07', 1, [$cabin->id]);

    $left = app(Availability::class)->left($centre->id, CarbonImmutable::parse('2026-11-06'), 2);

    expect($left['options'][$cabin->id])->toBe(1);
});

it('subtracts held places and never goes below zero', function () {
    [$centre, $cabin, $camping] = stayCentre();
    fakeHeld(['2026-11-06' => [$cabin->id => 5, $camping->id => 4]]);

    $left = app(Availability::class)->left($centre->id, CarbonImmutable::parse('2026-11-06'), 1);

    expect($left['options'][$cabin->id])->toBe(0)
        ->and($left['options'][$camping->id])->toBe(26);
});

it('reports unlimited extras as null and counts limited ones', function () {
    [$centre] = stayCentre();
    $breakfast = CentreExtra::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Breakfast'], 'price_tnd' => 15, 'per' => 'night']);
    $bike = CentreExtra::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Bike'], 'price_tnd' => 15, 'per' => 'stay', 'stock' => 3]);
    fakeHeld(['2026-11-07' => [$bike->id => 2]]);

    $left = app(Availability::class)->left($centre->id, CarbonImmutable::parse('2026-11-06'), 2);

    expect($left['extras'][$breakfast->id])->toBeNull()
        ->and($left['extras'][$bike->id])->toBe(1);
});

it('leaves deleted options out', function () {
    [$centre, $cabin] = stayCentre();
    $cabin->delete();

    expect(app(Availability::class)->left($centre->id, CarbonImmutable::parse('2026-11-06'), 1)['options'])->not->toHaveKey($cabin->id);
});
