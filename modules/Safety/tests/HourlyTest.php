<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\SendHourly;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

function sentAt(string $tunis, bool $force = false): int
{
    return app(SendHourly::class)(CarbonImmutable::parse($tunis, 'Africa/Tunis'), $force);
}

it('sends from 07:00 to 23:00 Tunis and never in between', function () {
    runningTrip($this);

    expect(sentAt('2026-10-10 06:59'))->toBe(0)
        ->and(sentAt('2026-10-10 07:00'))->toBe(2)
        ->and(sentAt('2026-10-10 23:00'))->toBe(2)
        ->and(sentAt('2026-10-10 23:01'))->toBe(0)
        ->and(sentAt('2026-10-10 03:00', force: true))->toBe(2);
    expect(SafetyMessage::query()->where('template', 'update')->count())->toBe(6);
});

it('skips contacts who have not said yes, paused ones until morning, and campers who turned messages off', function () {
    [, , [$amira, $anas]] = runningTrip($this);
    SafetyRecipient::query()->whereKey('+21698000000')->update(['state' => 'pending']);
    SafetyRecipient::query()->whereKey('+21698000001')->update(['paused_until' => CarbonImmutable::parse('2026-10-11 07:00', 'Africa/Tunis')->utc()]);

    expect(sentAt('2026-10-10 20:00'))->toBe(0)
        ->and(sentAt('2026-10-11 07:00'))->toBe(1);

    SafetySetting::of($anas->id)->fill(['message_contact' => false])->save();
    expect(sentAt('2026-10-11 08:00'))->toBe(0);
});

it('says once that a camper turned sharing off, then stays quiet about them', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    SafetySetting::of($amira->id)->fill(['sharing' => false])->save();

    sentAt('2026-10-10 10:00');
    sentAt('2026-10-10 11:00');

    expect(SafetyMessage::query()->where('phone', '+21698000000')->pluck('template')->all())->toBe(['sharing_off'])
        ->and(SafetyMessage::query()->where('phone', '+21698000001')->where('template', 'update')->count())->toBe(2);
});

it('writes in the contact’s own language over the camper’s choice', function () {
    [, , [$amira]] = runningTrip($this, 1);
    SafetyRecipient::query()->whereKey('+21698000000')->update(['locale' => 'fr']);

    sentAt('2026-10-10 10:00');

    expect(SafetyMessage::query()->where('template', 'update')->sole()->locale)->toBe('fr');
});

it('says the trip has ended once, then cleans up after a week', function () {
    [$network] = runningTrip($this, 1);

    $this->travelTo($network->ends_at->copy()->addMinute());
    app(CloseEndedNetworks::class)();
    app(CloseEndedNetworks::class)();
    expect(SafetyMessage::query()->where('template', 'ended')->count())->toBe(1);

    DB::table('safety_statuses')->insert(['network_id' => $network->id, 'member_index' => 1, 'status_at' => now(), 'via_user_id' => 'x', 'received_at' => now()]);
    $this->travelTo($network->ends_at->copy()->addDays(6));
    app(CloseEndedNetworks::class)();
    expect(DB::table('safety_statuses')->count())->toBe(1);

    $this->travelTo($network->ends_at->copy()->addDays(8));
    app(CloseEndedNetworks::class)();
    expect(DB::table('safety_statuses')->count())->toBe(0);

    $this->travelTo($network->ends_at->copy()->addDays(31));
    app(CloseEndedNetworks::class)();
    expect(SafetyMessage::query()->count())->toBe(0);
});

it('asks the trip contact at the first scan and sends them one group summary an hour', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-10 09:00', 'Africa/Tunis'));
    $trip = TripFactory::new()->create([
        'starts_at' => now()->addHour(), 'ends_at' => now()->addDays(2),
        'contact_name' => 'Office', 'contact_phone' => '+21671222333', 'contact_locale' => 'fr',
    ]);
    $request = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $request, codeFor($request))->assertOk();

    expect(SafetyMessage::query()->where(['phone' => '+21671222333', 'template' => 'trip_contact_confirm'])->sole()->locale)->toBe('fr');

    SafetyRecipient::query()->whereKey('+21671222333')->update(['state' => 'confirmed']);
    sentAt('2026-10-10 10:00');

    $summary = SafetyMessage::query()->where(['phone' => '+21671222333', 'template' => 'group_update'])->sole();
    expect($summary->body)->toContain($trip->title);
});
