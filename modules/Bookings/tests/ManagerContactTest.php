<?php

use Carbon\CarbonImmutable;
use Modules\Bookings\Models\Booking;
use Modules\Identity\Models\User;

it('refuses to accept a booking until the manager gave an emergency contact', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis'));
    [, $hedi, $camping, $cabin] = pins();
    $hedi->update(['emergency_contact' => null]);
    $amira = tripReady();
    $id = $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->json('booking.id');
    $accept = ['lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => []];

    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", $accept)
        ->assertStatus(409)->assertJsonPath('code', 'manager_contact_missing');
    expect(Booking::query()->find($id)->status)->toBe('pending');

    User::find($hedi->id)->update(['emergency_contact' => ['name' => 'Mounira', 'phone' => '+21695000000']]);
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", $accept)->assertOk();
});
