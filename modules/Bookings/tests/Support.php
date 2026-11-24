<?php

use Modules\Bookings\Models\Booking;
use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Identity\Models\User;
use Modules\Shared\Support\JoinCode;

/**
 * Pins de Tabarka as in the mockup: camping 25/person (30 places), cabin for 4 at 250 (3
 * cabins), a bike (3), unlimited lunch to order. Returns [centre, owner, camping, cabin, bike, lunch].
 *
 * @return array{0: Centre, 1: User, 2: StayOption, 3: StayOption, 4: CentreExtra, 5: CentreExtra}
 */
function pins(array $cabin = []): array
{
    $centre = Centre::factory()->create(['id' => 'pins-de-tabarka', 'checkin_from' => '14:00', 'open_months' => range(1, 12)]);
    $hedi = tripReady(['first_name' => 'Hedi']);
    app(LinkManager::class)->link($centre->id, $hedi->id);
    subscribe($centre->id);
    $camping = StayOption::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Camping access'], 'included' => [], 'unit' => 'person', 'price_tnd' => 25, 'default_allocation' => 30]);
    $cabin4 = StayOption::query()->create(array_merge(['centre_id' => $centre->id, 'name' => ['en' => 'Cabin for 4'], 'included' => [], 'unit' => 'unit', 'capacity' => 4, 'price_tnd' => 250, 'default_allocation' => 3, 'position' => 1], $cabin));
    $bike = CentreExtra::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Bike'], 'price_tnd' => 15, 'per' => 'stay', 'stock' => 3]);
    $lunch = CentreExtra::query()->create(['centre_id' => $centre->id, 'name' => ['en' => 'Lunch'], 'price_tnd' => null, 'per' => 'night', 'stock' => null, 'position' => 1]);

    return [$centre, $hedi, $camping, $cabin4, $bike, $lunch];
}

/** Amira's ask from the mockup: 6 people, one cabin for 4 and 2 camping, two nights from Fri 6 Nov. */
function stayAsk(string $cabinId, string $campingId, array $patch = []): array
{
    return array_merge([
        'checkIn' => '2026-11-06', 'nights' => 2, 'people' => 6, 'note' => 'Near the showers?',
        'lines' => [['optionId' => $cabinId, 'quantity' => 1], ['optionId' => $campingId, 'quantity' => 2]],
        'extras' => [],
    ], $patch);
}

/** An accepted booking for Fri 6 Nov; returns [booking, amira token, hedi]. */
function acceptedStay($test): array
{
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady();
    $id = $test->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->json('booking.id');
    $test->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => [],
    ])->assertOk();

    return [Booking::query()->findOrFail($id), tokenFor($amira), $hedi];
}

function stayCode(Booking $booking): string
{
    return JoinCode::at(base64_decode((string) $booking->code_secret, true), JoinCode::counter(now()->getTimestamp()));
}
