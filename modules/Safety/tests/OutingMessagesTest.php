<?php

use Carbon\CarbonImmutable;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\HandleInbound;
use Modules\Safety\Actions\SendMilestones;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMessage;

it('links each person\'s emergency contact when they join, as a trip scan does', function () {
    [, $anas, [$khalil]] = runningOuting($this, 1);

    expect(SafetyLink::query()->where(['user_id' => $khalil->id, 'kind' => 'emergency'])->value('phone'))->toBe('+21699000000')
        ->and(SafetyLink::query()->where(['user_id' => $anas->id, 'kind' => 'emergency'])->value('phone'))->toBe('+21699000009');
});

it('sends no scheduled message for an outing', function () {
    runningOuting($this);

    app(SendMilestones::class)(CarbonImmutable::parse('2026-10-10 12:00', 'Africa/Tunis'), true);

    expect(SafetyMessage::query()->where('direction', 'out')->count())->toBe(0);
});

it('tells only the person\'s own contact, worded for an outing, once a friend confirms', function () {
    [$network, $anas, [$khalil, $sarra]] = runningOuting($this);

    press($network, $sarra->id, 2, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    press($network, $anas->id, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => ALARM, 'at' => now()->addMinute()->getTimestamp()]);

    $sent = collect(dangerSent());
    expect($sent->pluck('template', 'phone')->all())->toBe(['+21699000000' => 'danger_outing'])
        ->and($sent->first()['body'])->toContain('Khalil')->toContain('Sarra')->toContain('Anas')->toContain('Zaghouan')->toContain('190');
});

it('raised for yourself goes at once; solved follows', function () {
    [$network, $anas, [$khalil]] = runningOuting($this);

    press($network, $khalil->id, 1, ['id' => ALARM, 'kind' => 1, 'target' => 1]);
    expect(collect(dangerSent())->pluck('template', 'phone')->all())->toBe(['+21699000000' => 'danger_self_outing']);

    press($network, $anas->id, 0, ['id' => 'bbbbbbbbbbbbbbbb', 'kind' => 6, 'target' => 1, 'ref' => ALARM, 'text' => 'Twisted ankle, walking out', 'at' => now()->addMinutes(5)->getTimestamp()]);
    expect(dangerSent('solved_outing'))->toHaveCount(1)
        ->and(dangerSent('solved_outing')[0]['body'])->toContain('Twisted ankle');
});

it('sends the outing\'s ended line when it closes', function () {
    [$network] = runningOuting($this, 1);
    $network->forceFill(['ends_at' => now()->subMinute()])->save();

    app(CloseEndedNetworks::class)();

    expect(collect(dangerSent())->pluck('template')->unique()->values()->all())->toBe(['ended_outing'])
        ->and(dangerSent('ended_outing')[0]['body'])->toContain('الصحاب'); // Darija, the contacts' default
});

it('still answers a family that asks for an update', function () {
    runningOuting($this, 1);
    $this->travelTo(CarbonImmutable::parse('2026-10-10 14:00', 'Africa/Tunis'));

    app(HandleInbound::class)('+21699000000', 'update');

    expect(SafetyMessage::query()->where(['phone' => '+21699000000', 'template' => 'update'])->count())->toBe(1);
});
