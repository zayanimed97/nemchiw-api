<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Services\Settings;
use Modules\Shared\Events\RequestChanged;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

/** A joined solo request on a trip, and the scan event the real scan raises. */
function scannedSolo(array $trip = []): TripRequest
{
    $request = TripRequestFactory::new()->forTrip(TripFactory::new()->create($trip))->joined()->create();
    event(new RequestChanged($request->id, $request->trip_id, $request->leader_id, $request->trip->organiser_id, 'scanned', 'camper'));

    return $request;
}

it('writes one line per scanned member of a party', function () {
    [$leader, $party, , $trip] = readyPartyOf($this, 3, ['price_tnd' => 60]);
    askAsParty($this, $leader, $party, $trip)->assertCreated();
    $request = TripRequest::query()->sole();
    acceptAsOrganiser($this, $request);

    scan($this, $request, codeFor($request))->assertOk();

    $lines = BillingLine::query()->get();
    expect($lines)->toHaveCount(4)
        ->and($lines->pluck('fee_millimes')->unique()->all())->toBe([6000])
        ->and($lines->pluck('fee_bps')->unique()->all())->toBe([1000])
        ->and($lines->pluck('organiser_id')->unique()->all())->toBe([$trip->organiser_id])
        ->and($lines->pluck('user_id')->sort()->values()->all())
        ->toBe($request->members()->pluck('user_id')->sort()->values()->all());
});

it('writes nothing for a free trip', function () {
    scannedSolo(['kind' => 'hike_community', 'price_tnd' => null]);

    expect(BillingLine::query()->count())->toBe(0);
});

it('writes each line once', function () {
    $request = scannedSolo(['price_tnd' => 60]);

    event(new RequestChanged($request->id, $request->trip_id, $request->leader_id, $request->trip->organiser_id, 'scanned', 'camper'));

    expect(BillingLine::query()->count())->toBe(1);
});

it('ignores every change but the scan', function () {
    $request = TripRequestFactory::new()->joined()->create();
    event(new RequestChanged($request->id, $request->trip_id, $request->leader_id, $request->trip->organiser_id, 'accepted', 'organiser'));

    expect(BillingLine::query()->count())->toBe(0);
});

it('keeps the rate a line was written with', function () {
    scannedSolo(['price_tnd' => 60]);
    app(Settings::class)->save(['feeBps' => 2000, 'rib' => null, 'holderName' => null], 'admin-1');
    scannedSolo(['price_tnd' => 60]);

    expect(BillingLine::query()->orderBy('id')->pluck('fee_millimes')->all())->toBe([6000, 12000]);
});

it('files a scan at 00:30 Tunis on the 1st under the new month', function () {
    $this->travelTo('2026-03-31 23:30:00');

    scannedSolo(['price_tnd' => 60]);

    expect(BillingLine::query()->sole()->month)->toBe('2026-04');
});

it('never fails the scan when a line cannot be written', function () {
    Exceptions::fake();
    Schema::drop('billing_settings');
    $request = TripRequestFactory::new()->forTrip(TripFactory::new()->create(['price_tnd' => 60]))->accepted()->create();

    scan($this, $request, codeFor($request))->assertOk();

    Exceptions::assertReported(QueryException::class);
});
