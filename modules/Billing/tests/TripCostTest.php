<?php

use Carbon\CarbonImmutable;
use Modules\Billing\Models\PublicHoliday;
use Modules\Billing\Services\TripCost;

it('charges 1 per weekday and 2 per weekend day', function (string $start, string $end, int $credits) {
    expect(app(TripCost::class)->quote(CarbonImmutable::parse($start), CarbonImmutable::parse($end))['credits'])->toBe($credits);
})->with([
    'weekday hike' => ['2026-12-08T07:00:00Z', '2026-12-08T15:00:00Z', 1],
    'weekend hike' => ['2026-12-13T07:00:00Z', '2026-12-13T15:00:00Z', 2],
    'weekday camping' => ['2026-12-09T15:00:00Z', '2026-12-10T10:00:00Z', 2],
    'weekend camping' => ['2026-12-12T09:00:00Z', '2026-12-13T15:00:00Z', 4],
    'fri to sun' => ['2026-12-11T15:00:00Z', '2026-12-13T15:00:00Z', 5],
    'late friday utc is saturday in tunis' => ['2026-12-11T23:30:00Z', '2026-12-12T15:00:00Z', 2],
]);

it('lists each Tunis day with its cost', function () {
    $q = app(TripCost::class)->quote(CarbonImmutable::parse('2026-12-11T15:00:00Z'), CarbonImmutable::parse('2026-12-12T15:00:00Z'));

    expect($q['days'])->toBe([
        ['date' => '2026-12-11', 'weekend' => false, 'holiday' => null, 'credits' => 1],
        ['date' => '2026-12-12', 'weekend' => true, 'holiday' => null, 'credits' => 2],
    ]);
});

it('charges a public holiday like a weekend day and names it', function () {
    PublicHoliday::query()->create(['date' => '2027-03-10', 'name' => 'Eid al-Fitr']);
    $q = app(TripCost::class)->quote(CarbonImmutable::parse('2027-03-10T07:00:00Z'), CarbonImmutable::parse('2027-03-10T15:00:00Z'));

    expect($q['credits'])->toBe(2)
        ->and($q['days'][0])->toMatchArray(['date' => '2027-03-10', 'weekend' => false, 'holiday' => 'Eid al-Fitr', 'credits' => 2]);
});
