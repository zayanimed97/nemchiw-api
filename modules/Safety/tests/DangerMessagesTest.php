<?php

use Modules\Safety\Actions\ApplyAlarm;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Actions\StoreEvents;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;

const ALARM = '0102030405060708';

/** A running trip (campers at 1 and 2, contacts +21698000000/1 confirmed), the organiser's contact +21697000000 confirmed too. */
function dangerTrip($test): array
{
    [$network, $organiser, $people] = runningTrip($test, 2);
    $organiser->update(['emergency_contact' => ['name' => 'Sami', 'phone' => '+21697000000']]);
    app(LinkEmergencyContact::class)($organiser->id);
    SafetyRecipient::query()->whereKey('+21697000000')->update(['state' => 'confirmed']);
    SafetyMessage::query()->delete();

    return [$network, $organiser, $people];
}

function press($network, string $uploaderId, int $author, array $event): void
{
    app(StoreEvents::class)($network, $uploaderId, [safetyEvent($network, $author, $event)]);
}

function dangerSent(?string $template = null): array
{
    return SafetyMessage::query()->where('direction', 'out')->when($template, fn ($q) => $q->where('template', $template))
        ->orderBy('created_at')->get(['phone', 'template', 'body'])->toArray();
}

it('tells nobody outside until a second person confirms', function () {
    [$network, $organiser, [$amira, $yasmine]] = dangerTrip($this);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    expect(dangerSent())->toBe([]);

    press($network, $organiser->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM, 'at' => now()->addMinute()->getTimestamp()]);

    $sent = collect(dangerSent());
    expect($sent->pluck('template', 'phone')->all())->toBe(['+21698000000' => 'danger', '+21697000000' => 'danger_organiser'])
        ->and($sent->firstWhere('phone', '+21698000000')['body'])->toContain($amira->first_name)->toContain($yasmine->first_name)->toContain($organiser->first_name)->toContain('190');
});

it('reaches the contact even when paused, at night, and with hourly messages off; never a pending or stopped one', function () {
    [$network, $organiser, [$amira, $yasmine]] = dangerTrip($this);
    $this->travelTo(now()->setTimezone('Africa/Tunis')->setTime(2, 30));
    SafetyRecipient::query()->whereKey('+21698000000')->update(['paused_until' => now()->addHours(5)]);
    SafetySetting::of($amira->id)->fill(['message_contact' => false])->save();
    SafetyRecipient::query()->whereKey('+21697000000')->update(['state' => 'stopped']);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $yasmine->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM]);

    expect(collect(dangerSent())->pluck('phone')->all())->toBe(['+21698000000']);

    SafetyRecipient::query()->whereKey('+21698000000')->update(['state' => 'pending']);
    press($network, $yasmine->id, 2, ['id' => 'bbbbbbbbbbbbbbbb', 'kind' => 1, 'target' => 1, 'at' => now()->addMinute()->getTimestamp()]);
    expect(dangerSent())->toHaveCount(1);
});

it('never writes about an alarm solved before anyone confirmed it', function () {
    [$network, $organiser, [, $yasmine]] = dangerTrip($this);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $yasmine->id, 2, ['id' => 'cccccccccccccccc', 'kind' => 6, 'target' => 1, 'ref' => ALARM, 'at' => now()->addMinute()->getTimestamp()]);
    press($network, $organiser->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM, 'at' => now()->addMinutes(2)->getTimestamp()]);

    expect(dangerSent())->toBe([]);
});

it('tells the same people when it is solved, with the note', function () {
    [$network, $organiser, [, $yasmine]] = dangerTrip($this);
    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $organiser->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM]);

    $this->travel(15)->minutes();
    press($network, $organiser->id, 0, ['id' => 'cccccccccccccccc', 'kind' => 6, 'target' => 1, 'ref' => ALARM, 'text' => 'She was low on sugar.']);

    $solved = collect(dangerSent('solved'));
    expect($solved->pluck('phone')->sort()->values()->all())->toBe(['+21697000000', '+21698000000'])
        ->and($solved->first()['body'])->toContain('She was low on sugar.');
    // Running again sends nothing new.
    app(ApplyAlarm::class)($network);
    expect(dangerSent())->toHaveCount(4);
});

it('writes once to the organiser\'s contact when the organiser is the one in danger, and to the trip contact', function () {
    [$network, $organiser, [$amira, $yasmine]] = dangerTrip($this);
    SafetyLink::query()->create(['user_id' => $organiser->id, 'kind' => 'trip_contact', 'subject_id' => $network->subject_id, 'phone' => '+21696000000', 'name' => 'Office', 'locale' => 'fr']);
    SafetyRecipient::query()->updateOrCreate(['phone' => '+21696000000'], ['state' => 'confirmed']);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 0]);
    press($network, $amira->id, 1, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 0, 'ref' => ALARM]);

    expect(collect(dangerSent())->pluck('template', 'phone')->sortKeys()->all())->toBe(['+21696000000' => 'danger', '+21697000000' => 'danger']);
});

it('counts a second raise by someone else as the confirmation', function () {
    [$network, $organiser, [, $yasmine]] = dangerTrip($this);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $organiser->id, 0, ['id' => 'dddddddddddddddd', 'kind' => 1, 'target' => 1, 'at' => now()->addSecond()->getTimestamp()]);

    expect(dangerSent('danger'))->toHaveCount(1);
});

it('sends danger raised for yourself at once, without a second person', function () {
    [$network, $organiser, [$amira]] = dangerTrip($this);

    press($network, $amira->id, 1, ['id' => ALARM, 'kind' => 1, 'target' => 1]);

    $sent = collect(dangerSent());
    expect($sent->pluck('template', 'phone')->all())->toBe(['+21698000000' => 'danger_self', '+21697000000' => 'danger_self_organiser'])
        ->and($sent->firstWhere('phone', '+21698000000')['body'])->toContain($amira->first_name)->toContain($organiser->first_name)->toContain('190');
});

it('still waits for a second person when danger is raised for someone else', function () {
    [$network, , [, $yasmine]] = dangerTrip($this);

    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);

    expect(dangerSent())->toBe([]);
});

it('tells the same people when danger raised for yourself is solved', function () {
    [$network, $organiser, [$amira]] = dangerTrip($this);
    press($network, $amira->id, 1, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $organiser->id, 0, ['id' => 'cccccccccccccccc', 'kind' => 6, 'target' => 1, 'ref' => ALARM, 'at' => now()->addMinute()->getTimestamp()]);

    expect(collect(dangerSent('solved'))->pluck('phone')->sort()->values()->all())->toBe(['+21697000000', '+21698000000']);
});

it('tells the family once when a raise heard late becomes the alarm, and still tells them it is solved', function () {
    [$network, $organiser, [, $yasmine]] = dangerTrip($this);
    $start = now()->getTimestamp();

    // Yasmine raises at +2 min, Amira confirms: the family hears. The organiser's earlier raise (+0)
    // only reaches the server later and becomes the alarm's name.
    press($network, $yasmine->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1, 'at' => $start + 120]);
    press($network, $organiser->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM, 'at' => $start + 130]);
    expect(dangerSent('danger'))->toHaveCount(1);
    press($network, $organiser->id, 0, ['id' => 'eeeeeeeeeeeeeeee', 'kind' => 1, 'target' => 1, 'at' => $start]);
    expect(dangerSent('danger'))->toHaveCount(1);

    // Solved by a phone that knew the alarm by Yasmine's raise.
    $this->travel(10)->minutes();
    press($network, $yasmine->id, 2, ['id' => 'cccccccccccccccc', 'kind' => 6, 'target' => 1, 'ref' => ALARM]);
    expect(collect(dangerSent('solved'))->pluck('phone')->sort()->values()->all())->toBe(['+21697000000', '+21698000000']);
});
