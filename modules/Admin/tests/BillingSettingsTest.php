<?php

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Admin\Filament\Pages\BillingSettings;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminAction;
use Modules\Billing\Services\Settings;

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    $this->actingAs($this->admin, 'admin');
});

it('saves the account and logs before and after', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: [
        'rib' => '12345678901234567890', 'holderName' => 'A Name',
    ])->assertHasNoFormErrors();

    expect(app(Settings::class)->get())->toBe(['rib' => '12345678901234567890', 'holderName' => 'A Name']);
    $log = AdminAction::query()->where('action', 'billing_settings.save')->sole();
    expect($log->target_kind)->toBe('billing_settings')
        ->and($log->changes['before']['rib'])->toBeNull()
        ->and($log->changes['after']['rib'])->toBe('12345678901234567890');
});

it('refuses a RIB of 19 digits', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: [
        'rib' => '1234567890123456789', 'holderName' => 'A Name',
    ])->assertHasFormErrors(['rib']);

    expect(app(Settings::class)->get()['rib'])->toBeNull();
});

it('lists the recent changes', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: ['rib' => null, 'holderName' => null]);

    expect(Livewire::test(BillingSettings::class)->instance()->getChanges())->toHaveCount(1);
});

it('sets the referral reward and logs it; 0 turns referrals off', function () {
    expect(app(Settings::class)->referralCredits())->toBe(4);

    Livewire::test(BillingSettings::class)->callAction(TestAction::make('referral'), data: ['credits' => 6])->assertHasNoFormErrors();
    expect(app(Settings::class)->referralCredits())->toBe(6);
    expect(AdminAction::query()->where('action', 'referral_credits.save')->sole()->changes)->toBe(['before' => 4, 'after' => 6]);

    Livewire::test(BillingSettings::class)->callAction(TestAction::make('referral'), data: ['credits' => 0])->assertHasNoFormErrors();
    expect(app(Settings::class)->referralCredits())->toBe(0);
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('referral'), data: ['credits' => 51])->assertHasFormErrors(['credits']);
});
