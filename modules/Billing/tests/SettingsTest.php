<?php

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Money;
use Modules\Billing\Support\Months;

it('starts at 10% with no account details', function () {
    expect(app(Settings::class)->get())->toBe(['feeBps' => 1000, 'rib' => null, 'holderName' => null]);
});

it('saves and returns before and after', function () {
    $result = app(Settings::class)->save(['feeBps' => 1250, 'rib' => '12345678901234567890', 'holderName' => 'A Name'], 'admin-1');

    expect(app(Settings::class)->get())->toBe(['feeBps' => 1250, 'rib' => '12345678901234567890', 'holderName' => 'A Name'])
        ->and($result['before']['feeBps'])->toBe(1000)
        ->and($result['after']['feeBps'])->toBe(1250);
});

it('refuses a RIB that is not 20 digits', function () {
    app(Settings::class)->save(['feeBps' => 1000, 'rib' => '1234', 'holderName' => 'A Name'], 'admin-1');
})->throws(ValidationException::class);

it('refuses a rate above 100%', function () {
    app(Settings::class)->save(['feeBps' => 10001, 'rib' => null, 'holderName' => null], 'admin-1');
})->throws(ValidationException::class);

it('computes the fee in millimes', function () {
    expect(Money::fee(60, 1000))->toBe(6000)
        ->and(Money::fee(45, 1000))->toBe(4500)
        ->and(Money::fee(55, 1250))->toBe(6875)
        ->and(Money::fee(7, 333))->toBe(233)
        ->and(Money::format(75000))->toBe('75')
        ->and(Money::format(24500))->toBe('24.5')
        ->and(Money::format(233))->toBe('0.233');
});

it('puts 00:30 Tunis on the 1st in the new month', function () {
    expect(Months::of(CarbonImmutable::parse('2026-03-31 23:30:00', 'UTC')))->toBe('2026-04')
        ->and(Months::dueAt('2026-04')->toIso8601String())->toBe('2026-04-07T23:00:00+00:00')
        ->and(Months::previous('2026-01'))->toBe('2025-12');
});
