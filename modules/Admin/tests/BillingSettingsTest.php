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

it('saves the rate as a percentage and logs before and after', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: [
        'feePercent' => '12.5', 'rib' => '12345678901234567890', 'holderName' => 'A Name',
    ])->assertHasNoFormErrors();

    expect(app(Settings::class)->get())->toBe(['feeBps' => 1250, 'rib' => '12345678901234567890', 'holderName' => 'A Name']);
    $log = AdminAction::query()->where('action', 'billing_settings.save')->sole();
    expect($log->target_kind)->toBe('billing_settings')
        ->and($log->changes['before']['feeBps'])->toBe(1000)
        ->and($log->changes['after']['feeBps'])->toBe(1250);
});

it('refuses a RIB of 19 digits', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: [
        'feePercent' => '10', 'rib' => '1234567890123456789', 'holderName' => 'A Name',
    ])->assertHasFormErrors(['rib']);

    expect(app(Settings::class)->get()['rib'])->toBeNull();
});

it('lists the recent changes', function () {
    Livewire::test(BillingSettings::class)->callAction(TestAction::make('edit'), data: ['feePercent' => '10', 'rib' => null, 'holderName' => null]);

    expect(Livewire::test(BillingSettings::class)->instance()->getChanges())->toHaveCount(1);
});
