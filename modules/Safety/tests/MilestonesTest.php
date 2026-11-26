<?php

use Illuminate\Support\Facades\Http;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Actions\SendMilestones;
use Modules\Safety\Channels\WhatsAppSafetyMessenger;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

/** Runs the 5-minute job at a Tunis time. */
function milestonesAt(string $tunis, bool $force = false): int
{
    test()->travelTo(tunis($tunis));

    return app(SendMilestones::class)(now()->toImmutable(), $force);
}

function sentCount(string $template, ?string $phone = null): int
{
    return SafetyMessage::query()->where('template', $template)->when($phone, fn ($q) => $q->where('phone', $phone))->count();
}

/** The running trip (starts 10:00 on 10 Oct), with Anas's contact made the same as Amira's. */
function sharedContactTrip($test): array
{
    [$network, $momen, [$amira, $anas]] = runningTrip($test);
    $amira->update(['first_name' => 'Amira']);
    $anas->update(['first_name' => 'Anas', 'emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);
    app(LinkEmergencyContact::class)($anas->id);
    SafetyMessage::query()->delete();

    return [$network, $momen, $amira, $anas];
}

it('sends arrival once when a camper comes within 3 km, and nothing hourly', function () {
    [$network, , [$amira]] = runningTrip($this);

    milestonesAt('2026-10-10 09:05');
    expect(sentCount('arrived'))->toBe(0);

    positioned($network, $amira->id, 1, 1, '2026-10-10 10:15');
    milestonesAt('2026-10-10 10:20');
    milestonesAt('2026-10-10 10:25');
    milestonesAt('2026-10-10 12:00');

    expect(sentCount('arrived', '+21698000000'))->toBe(1)
        ->and(sentCount('arrived', '+21698000001'))->toBe(1)
        ->and(sentCount('update'))->toBe(0);
});

it('falls back to an hour after the start, saying they are on the way', function () {
    runningTrip($this);
    SafetyRecipient::query()->update(['locale' => 'en']);

    expect(milestonesAt('2026-10-10 10:55'))->toBe(0);
    milestonesAt('2026-10-10 11:00');

    expect(sentCount('arrived'))->toBe(2)
        ->and(SafetyMessage::query()->where('template', 'arrived')->first()->body)->toContain('on the way');
});

it('sends one message to a contact following two campers', function () {
    sharedContactTrip($this);

    milestonesAt('2026-10-10 11:00');

    $body = SafetyMessage::query()->where(['template' => 'arrived', 'phone' => '+21698000000'])->sole()->body;
    expect($body)->toContain('Amira')->toContain('Anas')
        ->and(sentCount('arrived'))->toBe(1);
});

it('sends sharing_off once and arrival for the other camper', function () {
    [, , $amira] = sharedContactTrip($this);
    SafetySetting::of($amira->id)->fill(['sharing' => false])->save();

    milestonesAt('2026-10-10 11:00');
    milestonesAt('2026-10-10 11:05');

    expect(sentCount('sharing_off', '+21698000000'))->toBe(1)
        ->and(SafetyMessage::query()->where(['template' => 'arrived', 'phone' => '+21698000000'])->sole()->body)
        ->toContain('Anas')->not->toContain('Amira');
});

it('sends the evening at 21:00 each night, never late', function () {
    runningTrip($this);

    milestonesAt('2026-10-10 20:55');
    expect(sentCount('evening'))->toBe(0);

    milestonesAt('2026-10-10 21:00');
    milestonesAt('2026-10-10 21:05');
    expect(sentCount('evening'))->toBe(2);

    // The scheduler was down all evening on the 11th.
    milestonesAt('2026-10-11 23:10');
    expect(sentCount('evening'))->toBe(2);
});

it('sends the evening on every night of a longer trip', function () {
    $this->travelTo(tunis('2026-10-10 09:00'));
    [$network, , [$amira]] = safetyTrip($this, 1, ['starts_at' => now()->addHour(), 'ends_at' => now()->addDays(3)]);
    $amira->update(['emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);
    app(LinkEmergencyContact::class)($amira->id);
    SafetyRecipient::query()->whereKey('+21698000000')->update(['state' => 'confirmed']);

    milestonesAt('2026-10-10 21:00');
    milestonesAt('2026-10-11 22:59');
    milestonesAt('2026-10-12 21:30');

    expect(sentCount('evening'))->toBe(3)
        ->and(sentCount('arrived'))->toBe(1);
});

it('gives the trip contact the group arrival and evening', function () {
    $this->travelTo(tunis('2026-10-10 09:00'));
    $trip = TripFactory::new()->create([
        'starts_at' => now()->addHour(), 'ends_at' => now()->addDays(2),
        'contact_name' => 'Office', 'contact_phone' => '+21671222333', 'contact_locale' => 'fr',
    ]);
    $request = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $request, codeFor($request))->assertOk();
    SafetyRecipient::query()->whereKey('+21671222333')->update(['state' => 'confirmed']);

    milestonesAt('2026-10-10 11:00');
    milestonesAt('2026-10-10 21:00');
    milestonesAt('2026-10-10 21:05');

    expect(sentCount('group_arrived', '+21671222333'))->toBe(1)
        ->and(sentCount('group_evening', '+21671222333'))->toBe(1)
        ->and(sentCount('group_update'))->toBe(0)
        ->and(SafetyMessage::query()->where('template', 'group_arrived')->sole()->body)->toContain($trip->title);
});

it('sends nothing scheduled for outings', function () {
    [$network] = runningTrip($this);
    $network->forceFill(['kind' => 'outing'])->save();

    expect(milestonesAt('2026-10-10 11:00'))->toBe(0)
        ->and(milestonesAt('2026-10-10 21:00'))->toBe(0);
});

it('skips contacts who have not said yes, paused ones, and campers who turned messages off', function () {
    [, , [$amira, $anas]] = runningTrip($this);
    SafetyRecipient::query()->whereKey('+21698000000')->update(['state' => 'pending']);
    SafetyRecipient::query()->whereKey('+21698000001')->update(['paused_until' => tunis('2026-10-11 07:00')->utc()]);

    expect(milestonesAt('2026-10-10 11:00'))->toBe(0)
        ->and(milestonesAt('2026-10-10 21:00'))->toBe(0);

    SafetyRecipient::query()->whereKey('+21698000001')->update(['paused_until' => null]);
    SafetySetting::of($anas->id)->fill(['message_contact' => false])->save();
    expect(milestonesAt('2026-10-11 21:00'))->toBe(0);
});

it('says the trip ended once per contact', function () {
    [$network] = sharedContactTrip($this);

    $this->travelTo($network->ends_at->copy()->addMinute());
    app(CloseEndedNetworks::class)();
    app(CloseEndedNetworks::class)();

    $ended = SafetyMessage::query()->where('template', 'ended')->sole();
    expect($ended->phone)->toBe('+21698000000')
        ->and($ended->body)->toContain('Amira')->toContain('Anas');
});

it('sends arrival as plain text inside a window the contact opened', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]])]);
    SafetyRecipient::query()->create(['phone' => '+21698000009', 'state' => 'confirmed', 'last_inbound_at' => now()->subHour()]);
    $messenger = new WhatsAppSafetyMessenger(
        ['token' => 't', 'phone_number_id' => '1', 'graph_version' => 'v21.0', 'languages' => ['en' => 'en']],
        config('safety.templates'),
    );

    $messenger->send('+21698000009', 'arrived', 'en', ['trip' => 'T', 'lines' => 'Amira arrived at 10:20', 'reachable' => '']);
    $messenger->send('+21698000008', 'evening', 'en', ['trip' => 'T', 'lines' => 'x', 'group' => '', 'reachable' => '', 'ends' => '']);

    Http::assertSent(fn ($r) => $r['to'] === '21698000009' && $r['type'] === 'text');
    Http::assertSent(fn ($r) => $r['to'] === '21698000008' && $r['type'] === 'template' && $r['template']['name'] === 'nemchiw_evening');
});

it('sends nothing overnight; the arrival waits for 07:00 and keeps its time', function () {
    $this->travelTo(tunis('2026-10-10 03:00'));
    [$network, , [$amira, $anas]] = safetyTrip($this, 2, ['starts_at' => now()->addHours(2), 'ends_at' => now()->addDay()]);
    foreach ([$amira, $anas] as $i => $person) {
        $person->update(['emergency_contact' => ['name' => 'Mama', 'phone' => "+2169800000{$i}"]]);
        app(LinkEmergencyContact::class)($person->id);
    }
    SafetyRecipient::query()->update(['state' => 'confirmed', 'locale' => 'en']);
    SafetySetting::of($anas->id)->fill(['sharing' => false])->save();
    SafetyMessage::query()->delete();

    positioned($network, $amira->id, 1, 0.5, '2026-10-10 04:40');
    expect(milestonesAt('2026-10-10 04:45'))->toBe(0)
        ->and(milestonesAt('2026-10-10 06:55'))->toBe(0);

    milestonesAt('2026-10-10 07:00');
    expect(SafetyMessage::query()->where('template', 'arrived')->sole()->body)->toContain('04:40')
        ->and(sentCount('sharing_off'))->toBe(1);
});

it('sends no evening before the trip has started', function () {
    $this->travelTo(tunis('2026-10-10 09:00'));
    [, , [$amira]] = safetyTrip($this, 1, ['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(3)]);
    $amira->update(['emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);
    app(LinkEmergencyContact::class)($amira->id);
    SafetyRecipient::query()->update(['state' => 'confirmed']);

    milestonesAt('2026-10-10 21:00');
    milestonesAt('2026-10-11 21:00');
    expect(sentCount('evening'))->toBe(0);

    milestonesAt('2026-10-12 21:00');
    expect(sentCount('evening'))->toBe(1);
});

it('splits an evening too long for one WhatsApp message', function () {
    [$network, $momen, $people] = runningTrip($this, 6);
    $network->refresh();
    foreach ($people as $i => $person) {
        $person->update(['first_name' => "Camper{$i}", 'emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);
        app(LinkEmergencyContact::class)($person->id);
        SafetySetting::of($person->id)->fill(['families_can_call' => true])->save();
    }
    SafetyRecipient::query()->update(['state' => 'confirmed', 'locale' => 'fr']);
    $this->travelTo(tunis('2026-10-10 20:50'));
    foreach ($people as $i => $person) {
        carried($network, $person->id, $i + 1, ['battery' => 55, 'hasData' => true, 'lat' => 36.71234 + $i / 100, 'lng' => 8.71234, 'accuracyM' => 10, 'positionAt' => now()->getTimestamp()]);
    }
    SafetyMessage::query()->delete();

    milestonesAt('2026-10-10 21:00');

    $bodies = SafetyMessage::query()->where('template', 'evening')->pluck('body');
    expect($bodies->count())->toBeGreaterThan(1)
        ->and($bodies->every(fn ($b) => mb_strlen($b) <= 1024))->toBeTrue();
    foreach ($people as $i => $person) {
        expect($bodies->filter(fn ($b) => str_contains($b, "Camper{$i} : "))->count())->toBe(1);
    }
});
