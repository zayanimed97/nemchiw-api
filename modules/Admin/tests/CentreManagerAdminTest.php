<?php

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Centres\Pages\EditCentre;
use Modules\Admin\Filament\Resources\Centres\Pages\ListCentres;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\Centre;
use Modules\Organisers\Models\Organiser;

beforeEach(fn () => $this->actingAs(Admin::factory()->create(), 'admin'));

it('links a manager found by verified phone and logs it', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();

    Livewire::test(EditCentre::class, ['record' => $centre->id])
        ->callAction('linkManager', data: ['contact' => $hedi->phone])
        ->assertHasNoActionErrors();

    expect(app(CentreManagers::class)->ownerOf($centre->id))->toBe($hedi->id)
        ->and(AdminAction::query()->where('action', 'centre.link')->where('target_id', $centre->id)->exists())->toBeTrue();
});

it('shows who manages the centre, in the list and on the page', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();

    Livewire::test(EditCentre::class, ['record' => $centre->id])->assertSee('Manager: none linked');
    Livewire::test(ListCentres::class)->assertSee('None linked');

    app(LinkManager::class)->link($centre->id, $hedi->id);

    Livewire::test(EditCentre::class, ['record' => $centre->id])
        ->assertSee("{$hedi->first_name} {$hedi->last_name}")
        ->assertSee($hedi->phone);
    Livewire::test(ListCentres::class)
        ->assertTableColumnStateSet('manager', "{$hedi->first_name} {$hedi->last_name}", record: $centre);
});

it('refuses an organiser before linking', function () {
    $centre = Centre::factory()->create();
    $momen = tripReady();
    Organiser::query()->create(['user_id' => $momen->id, 'certified_at' => now()]);

    Livewire::test(EditCentre::class, ['record' => $centre->id])
        ->callAction('linkManager', data: ['contact' => $momen->phone])
        ->assertHasActionErrors(['contact']);

    expect(app(CentreManagers::class)->ownerOf($centre->id))->toBeNull();
});

it('says when nobody has that contact', function () {
    $centre = Centre::factory()->create();

    Livewire::test(EditCentre::class, ['record' => $centre->id])
        ->callAction('linkManager', data: ['contact' => '+21629999999'])
        ->assertHasActionErrors(['contact']);
});

it('unlinks a manager', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();
    Livewire::test(EditCentre::class, ['record' => $centre->id])->callAction('linkManager', data: ['contact' => $hedi->phone]);

    Livewire::test(EditCentre::class, ['record' => $centre->id])->callAction('unlinkManager');

    expect(app(CentreManagers::class)->ownerOf($centre->id))->toBeNull()
        ->and(AdminAction::query()->where('action', 'centre.unlink')->exists())->toBeTrue();
});

it('takes a centre off bookings and puts it back', function () {
    $centre = Centre::factory()->create();

    Livewire::test(EditCentre::class, ['record' => $centre->id])->callAction('takeOffBookings');
    expect($centre->fresh()->bookings_off_at)->not->toBeNull();

    Livewire::test(EditCentre::class, ['record' => $centre->id])->callAction('putBackOnBookings');
    expect($centre->fresh()->bookings_off_at)->toBeNull()
        ->and(AdminAction::query()->whereIn('action', ['centre.off', 'centre.on'])->count())->toBe(2);
});

it('shows the manager’s edits newest first', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();
    DB::table('centre_edits')->insert([
        ['centre_id' => $centre->id, 'user_id' => $hedi->id, 'field' => 'checkinFrom', 'before' => null, 'after' => '"14:00"', 'created_at' => '2026-11-01 10:00:00.000'],
        ['centre_id' => $centre->id, 'user_id' => $hedi->id, 'field' => 'option:abc', 'before' => '{"price_tnd":230}', 'after' => '{"price_tnd":250}', 'created_at' => '2026-11-02 21:04:00.000'],
    ]);

    Livewire::test(EditCentre::class, ['record' => $centre->id])
        ->mountAction('history')
        ->assertSeeInOrder(['option:abc', 'checkinFrom']);
});
