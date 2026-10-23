<?php

use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Bookings\Pages\ListBookings;
use Modules\Admin\Filament\Resources\Centres\Pages\EditCentre;
use Modules\Admin\Models\Admin;
use Modules\Bookings\Models\Booking;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis')));

it('declines pending requests when the centre is taken off bookings', function () {
    [, , $camping, $cabin] = pins();
    $id = $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->json('booking.id');
    $this->actingAs(Admin::factory()->create(), 'admin');

    Livewire::test(EditCentre::class, ['record' => 'pins-de-tabarka'])->callAction('takeOffBookings');

    expect(Booking::query()->find($id))->status->toBe('declined')->ended_by->toBe('admin');
});

it('lists bookings in the admin', function () {
    [$booking] = acceptedStay($this);
    $this->actingAs(Admin::factory()->create(), 'admin');

    Livewire::test(ListBookings::class)->assertCanSeeTableRecords([$booking]);
});
