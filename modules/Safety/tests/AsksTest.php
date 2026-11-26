<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Safety\Actions\HandleInbound;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Actions\SendMilestones;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Shared\Events\SafetyRoundRequested;

it('answers update at night with the latest status and asks phones with data for a fresh round', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    $this->travelTo(CarbonImmutable::parse('2026-10-11 01:12', 'Africa/Tunis'));
    carried($network, $anas->id, 2, ['hasData' => true]);
    Event::fake([SafetyRoundRequested::class]);

    app(HandleInbound::class)('+21698000000', 'update');

    expect(SafetyMessage::query()->where(['phone' => '+21698000000', 'template' => 'update'])->count())->toBe(1);
    Event::assertDispatched(SafetyRoundRequested::class, fn ($e) => $e->networkId === $network->id && $e->userIds === [$anas->id]);
});

it('sends a fresh update when a newer status lands within 3 minutes, not after', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    $this->travelTo(CarbonImmutable::parse('2026-10-11 01:12', 'Africa/Tunis'));
    app(HandleInbound::class)('+21698000000', 'update');

    $this->travelTo(CarbonImmutable::parse('2026-10-11 01:14', 'Africa/Tunis'));
    $this->withToken(tokenFor($anas))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [safetyEntry($network, 1, ['battery' => 5])]])->assertOk();
    expect(SafetyMessage::query()->where('template', 'fresh_update')->count())->toBe(1);

    app(HandleInbound::class)('+21698000000', 'update');
    $this->travelTo(CarbonImmutable::parse('2026-10-11 01:20', 'Africa/Tunis'));
    $this->withToken(tokenFor($anas))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [safetyEntry($network, 1, ['battery' => 4])]])->assertOk();
    expect(SafetyMessage::query()->where('template', 'fresh_update')->count())->toBe(1);
});

it('answers for every camper of the same contact, and Stop stops them all', function () {
    [, , [$amira]] = runningTrip($this, 1);
    $this->travelTo(CarbonImmutable::parse('2026-10-10 09:00', 'Africa/Tunis'));
    [, , [$sister]] = safetyTrip($this, 1, ['starts_at' => now()->addHour(), 'ends_at' => now()->addDays(2)]);
    $sister->update(['emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);
    app(LinkEmergencyContact::class)($sister->id);
    SafetyMessage::query()->delete();

    app(HandleInbound::class)('+21698000000', 'update');
    expect(SafetyMessage::query()->where('template', 'update')->pluck('member_user_id')->sort()->values()->all())
        ->toBe(collect([$amira->id, $sister->id])->sort()->values()->all());

    app(HandleInbound::class)('+21698000000', 'stop');
    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('stopped')
        ->and(app(SendMilestones::class)(CarbonImmutable::parse('2026-10-10 12:00', 'Africa/Tunis')))->toBe(0);
});

it('says so when no trip is running', function () {
    tripReady(['emergency_contact' => null]);
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);
    $this->withToken(tokenFor($amira))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000009']])->assertOk();
    SafetyRecipient::query()->whereKey('+21698000009')->update(['state' => 'confirmed']);

    app(HandleInbound::class)('+21698000009', 'آخر خبر');

    expect(SafetyMessage::query()->where('direction', 'out')->latest('id')->first()->body)->toContain(__('safety::safety.no_trip_reply', [], 'ar'));
});
