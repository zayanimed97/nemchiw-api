<?php

use Illuminate\Validation\ValidationException;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Money;

it('starts with no account details', function () {
    expect(app(Settings::class)->get())->toBe(['rib' => null, 'holderName' => null]);
});

it('saves and returns before and after', function () {
    $result = app(Settings::class)->save(['rib' => '12345678901234567890', 'holderName' => 'A Name'], 'admin-1');

    expect(app(Settings::class)->get())->toBe(['rib' => '12345678901234567890', 'holderName' => 'A Name'])
        ->and($result['before']['rib'])->toBeNull()
        ->and($result['after']['rib'])->toBe('12345678901234567890');
});

it('refuses a RIB that is not 20 digits', function () {
    app(Settings::class)->save(['rib' => '1234', 'holderName' => 'A Name'], 'admin-1');
})->throws(ValidationException::class);

it('formats millimes as TND', function () {
    expect(Money::format(75000))->toBe('75')
        ->and(Money::format(24500))->toBe('24.5')
        ->and(Money::format(233))->toBe('0.233');
});
