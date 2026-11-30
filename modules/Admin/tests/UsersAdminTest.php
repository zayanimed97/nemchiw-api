<?php

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Admin\Filament\Resources\Users\Pages\ListUsers;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Identity\Contracts\Accounts;
use Modules\Organisers\Models\OrganiserApplication;

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

it('bans from the users list and logs it', function () {
    $user = tripReady(['first_name' => 'Hamza']);

    Livewire::test(ListUsers::class)
        ->searchTable('Hamza')
        ->assertCanSeeTableRecords([$user])
        ->callAction(TestAction::make('ban')->table($user), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(ListUsers::class)->callAction(TestAction::make('ban')->table($user), data: ['reason' => 'Harassment']);

    expect(app(Accounts::class)->isBanned($user->id))->toBeTrue()
        ->and(AdminAction::query()->where('action', 'user.ban')->where('target_id', $user->id)->exists())->toBeTrue();
});

it('unbans', function () {
    $user = tripReady();
    app(Accounts::class)->ban($user->id, 'Mistake', (string) $this->admin->id);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('ban')->table($user))
        ->callAction(TestAction::make('unban')->table($user));

    expect(app(Accounts::class)->isBanned($user->id))->toBeFalse()
        ->and(AdminAction::query()->where('action', 'user.unban')->exists())->toBeTrue();
});

it('finds an organiser by the name they organise under, and filters organisers', function () {
    $organiser = tripReady(['first_name' => 'Yosri']);
    OrganiserApplication::query()->create([
        'user_id' => $organiser->id, 'name' => 'Yosri organisateur', 'regions' => ['tunis'], 'experience_years' => 8,
        'status' => 'approved', 'submitted_at' => now(), 'decided_at' => now(),
    ]);
    $camper = tripReady(['first_name' => 'Hamza']);

    Livewire::test(ListUsers::class)
        ->searchTable('organisateur')
        ->assertCanSeeTableRecords([$organiser])
        ->assertCanNotSeeTableRecords([$camper]);
    Livewire::test(ListUsers::class)
        ->filterTable('organisers', true)
        ->assertCanSeeTableRecords([$organiser])
        ->assertCanNotSeeTableRecords([$camper]);
});
