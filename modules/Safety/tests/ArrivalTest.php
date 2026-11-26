<?php

use Carbon\CarbonImmutable;
use Modules\Bookings\Contracts\Stays;
use Modules\Centres\Models\Centre;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Services\NetworkPlace;
use Modules\Safety\Services\NetworkState;

/** About 1 km of latitude, in degrees. */
const KM_LAT = 0.0089932;

function tunis(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Africa/Tunis');
}

/** Puts member `$index` `$km` north of the place, position taken at `$at` (Tunis). */
function positioned(SafetyNetwork $network, string $viaUserId, int $index, float $km, string $at): void
{
    test()->travelTo(tunis($at));
    $place = app(NetworkPlace::class)->of($network);
    carried($network, $viaUserId, $index, [
        'statusAt' => tunis($at)->getTimestamp(), 'lat' => $place['lat'] + $km * KM_LAT, 'lng' => $place['lng'],
        'accuracyM' => 10, 'positionAt' => tunis($at)->getTimestamp(),
    ]);
}

it('counts a camper within 3 km of the place as arrived, at their position time', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    positioned($network, $amira->id, 1, 2.9, '2026-10-10 10:20');
    positioned($network, $anas->id, 2, 3.1, '2026-10-10 10:20');

    $state = NetworkState::load($network, tunis('2026-10-10 10:30'));

    expect($state->arrivedAt($amira->id)?->equalTo(tunis('2026-10-10 10:20')))->toBeTrue()
        ->and($state->arrivedAt($anas->id))->toBeNull();
});

it('ignores positions from before start minus one hour', function () {
    [$network, , [$amira]] = runningTrip($this, 1);

    positioned($network, $amira->id, 1, 0.5, '2026-10-10 08:30');
    expect(NetworkState::load($network, tunis('2026-10-10 08:40'))->arrivedAt($amira->id))->toBeNull();

    positioned($network, $amira->id, 1, 0.5, '2026-10-10 09:00');
    expect(NetworkState::load($network, tunis('2026-10-10 09:05'))->arrivedAt($amira->id)?->equalTo(tunis('2026-10-10 09:00')))->toBeTrue();
});

it('falls back to an hour after the start', function () {
    [$network, , [$amira]] = runningTrip($this, 1);

    expect(NetworkState::load($network, tunis('2026-10-10 10:59'))->arrivalDue([$amira->id]))->toBeFalse()
        ->and(NetworkState::load($network, tunis('2026-10-10 11:00'))->arrivalDue([$amira->id]))->toBeTrue();
});

it('is due as soon as one of the contact’s campers has arrived', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    positioned($network, $anas->id, 2, 1, '2026-10-10 10:10');

    expect(NetworkState::load($network, tunis('2026-10-10 10:15'))->arrivalDue([$amira->id, $anas->id]))->toBeTrue()
        ->and(NetworkState::load($network, tunis('2026-10-10 10:15'))->arrivalDue([$amira->id]))->toBeFalse();
});

it('starts a trip network at the trip’s start', function () {
    [$network] = runningTrip($this, 1);

    expect(NetworkState::load($network, tunis('2026-10-10 09:00'))->startsAt()->equalTo(tunis('2026-10-10 10:00')))->toBeTrue();
});

it('gives a stay the check-in time as its start', function () {
    $this->travelTo(tunis('2026-11-01 09:00'));
    [$booking] = acceptedStay($this);

    Centre::query()->whereKey('pins-de-tabarka')->update(['checkin_from' => '15:00']);
    expect(app(Stays::class)->safetyContext($booking->id)['startsAt'])->toBe(tunis('2026-11-06 15:00')->toIso8601String());

    Centre::query()->whereKey('pins-de-tabarka')->update(['checkin_from' => null]);
    expect(app(Stays::class)->safetyContext($booking->id)['startsAt'])->toBe(tunis('2026-11-06 14:00')->toIso8601String());
});
