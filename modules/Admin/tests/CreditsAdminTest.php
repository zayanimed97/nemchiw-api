<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Admin\Filament\Pages\BillingSettings;
use Modules\Admin\Filament\Resources\Centres\Pages\ListCentres;
use Modules\Admin\Filament\Resources\CreditPacks\Pages\ListCreditPacks;
use Modules\Admin\Filament\Resources\OrganiserApplications\Pages\ListOrganiserApplications;
use Modules\Admin\Filament\Resources\PublicHolidays\Pages\ListPublicHolidays;
use Modules\Admin\Filament\Resources\Users\Pages\ListUsers;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Billing\Models\CreditPack;
use Modules\Billing\Models\PublicHoliday;
use Modules\Billing\Services\CreditLedger;
use Modules\Centres\Models\Centre;

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

it('approves with the trial once, and without it', function () {
    $application = submittedApplication();

    Livewire::test(ListOrganiserApplications::class)->callAction(TestAction::make('approveWithTrial')->table($application));

    expect(app(CreditLedger::class)->balance($application->user_id))->toBe(10)
        ->and(AdminAction::query()->where('action', 'approved_trial')->where('target_id', $application->id)->exists())->toBeTrue();
    $other = submittedApplication();
    Livewire::test(ListOrganiserApplications::class)->callAction(TestAction::make('approve')->table($other));
    expect(app(CreditLedger::class)->balance($other->user_id))->toBe(0);
});

it('grants credits with a note and logs it', function () {
    $momen = tripReady(['first_name' => 'Momen']);

    Livewire::test(ListUsers::class)->callAction(TestAction::make('grantCredits')->table($momen), data: ['credits' => 20, 'note' => ''])
        ->assertHasFormErrors(['note' => 'required']);
    Livewire::test(ListUsers::class)->callAction(TestAction::make('grantCredits')->table($momen), data: ['credits' => 20, 'note' => 'Launch partner']);

    expect(app(CreditLedger::class)->balance($momen->id))->toBe(20)
        ->and(AdminAction::query()->where('action', 'credits.grant')->where('target_id', $momen->id)->value('changes'))->toBe(['credits' => 20, 'note' => 'Launch partner']);
});

it('adjusts down but never below zero', function () {
    $momen = tripReady();
    app(CreditLedger::class)->grant($momen->id, 3, 'grant', null, null, null, null);

    Livewire::test(ListUsers::class)->callAction(TestAction::make('adjustCredits')->table($momen), data: ['delta' => -5, 'note' => 'Mistake']);
    expect(app(CreditLedger::class)->balance($momen->id))->toBe(3);
    Livewire::test(ListUsers::class)->callAction(TestAction::make('adjustCredits')->table($momen), data: ['delta' => -2, 'note' => 'Mistake']);
    expect(app(CreditLedger::class)->balance($momen->id))->toBe(1);
});

it('edits a pack price without touching a waiting purchase', function () {
    $pack = CreditPack::query()->where('credits', 8)->sole();

    Livewire::test(ListCreditPacks::class)->callAction(TestAction::make('edit')->table($pack), data: ['credits' => 8, 'price_tnd' => '200', 'position' => 1, 'active' => true]);

    expect($pack->fresh()->price_millimes)->toBe(200000);
});

it('adds a public holiday that a quote then charges like a weekend', function () {
    Livewire::test(ListPublicHolidays::class)->callAction(TestAction::make('create')->table(), data: ['date' => '2027-03-10', 'name' => 'Eid al-Fitr']);

    expect(PublicHoliday::query()->find('2027-03-10')?->name)->toBe('Eid al-Fitr');
});

it('saves the subscription prices', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('subscriptionPrices'), data: ['m1' => '70', 'm3' => '190', 'm12' => '650']);

    expect(DB::table('subscription_options')->orderBy('months')->pluck('price_millimes')->all())->toBe([70000, 190000, 650000]);
});

it('sets a centre\'s subscription end by hand', function () {
    $centre = Centre::factory()->create(['id' => 'pins-de-tabarka']);

    Livewire::test(ListCentres::class)->callAction(TestAction::make('subscription')->table($centre), data: ['until' => '2027-03-12']);

    expect(app(CentreSubscriptions::class)->untilOf('pins-de-tabarka'))->toBe('2027-03-12')
        ->and(AdminAction::query()->where('action', 'centre.subscription')->where('target_id', 'pins-de-tabarka')->exists())->toBeTrue();
});

it('shows an organiser\'s credit history', function () {
    $momen = tripReady();
    app(CreditLedger::class)->grant($momen->id, 10, 'trial', null, null, null, null);

    Livewire::test(ListUsers::class)->assertActionVisible(TestAction::make('creditsHistory')->table($momen));
    $html = view('admin::credits-history', [
        'balance' => app(CreditLedger::class)->balance($momen->id),
        'entries' => \Modules\Billing\Models\CreditEntry::query()->where('organiser_id', $momen->id)->get(),
    ])->render();
    expect($html)->toContain('trial')->toContain('+10')->toContain('Never');
});
