<?php

use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Models\Centre;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Support\JoinCode;

it('stores a booking with its lines, extras and members', function () {
    $centre = Centre::factory()->create();
    $amira = tripReady();

    $booking = Booking::query()->create([
        'centre_id' => $centre->id, 'leader_id' => $amira->id, 'check_in' => '2026-11-06', 'nights' => 2, 'people' => 6,
        'status' => BookingStatus::PENDING, 'code_secret' => random_bytes(32),
    ]);
    $booking->lines()->create(['option_id' => 'o1', 'name' => ['en' => 'Cabin for 4'], 'unit' => 'unit', 'capacity' => 4, 'price_tnd' => 250, 'quantity' => 1, 'asked_quantity' => 1]);
    $booking->extras()->create(['extra_id' => 'e1', 'name' => ['en' => 'Lunch'], 'per' => 'night', 'price_tnd' => null, 'quantity' => 6, 'asked_quantity' => 6, 'limited' => false]);
    $booking->members()->create(['user_id' => $amira->id]);

    $fresh = Booking::query()->with(['lines', 'extras', 'members'])->findOrFail($booking->id);

    expect($fresh->check_in->format('Y-m-d'))->toBe('2026-11-06')
        ->and($fresh->lines->first()->name)->toBe(['en' => 'Cabin for 4'])
        ->and($fresh->extras->first()->price_tnd)->toBeNull()
        ->and($fresh->members)->toHaveCount(1)
        ->and(strlen($fresh->code_secret))->toBe(32)
        ->and($fresh->toArray())->not->toHaveKey('code_secret');
});

it('says which changes end a booking', function () {
    expect(BookingChanged::ENDINGS)->toBe(['declined', 'withdrawn', 'cancelled', 'closed', 'lapsed']);
});

it('keeps the join code maths in Shared', function () {
    // RFC 6238 SHA-256 vector, truncated to 6 digits: T = 59 s, step 30.
    expect(JoinCode::at('12345678901234567890123456789012', 1))->toBe('119246');
});
