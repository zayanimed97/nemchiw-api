<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\SafetyEventStored;
use Modules\Shared\Events\SafetyNudgeDue;
use Modules\Shared\Events\SafetyRosterChanged;
use Modules\Shared\Events\SafetyRoundRequested;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

function safetyPhone(string $locale = 'en'): User
{
    $user = User::factory()->create();
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'ios', 'locale' => $locale, 'last_seen_at' => now()]);

    return $user;
}

function safetyPushes(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

it('wakes only the given phones, silently, for a fresh round', function () {
    [$anas, $amira] = [safetyPhone(), safetyPhone()];

    event(new SafetyRoundRequested('net1', [$anas->id]));

    $push = safetyPushes($anas)[0];
    expect($push)->toMatchArray(['_contentAvailable' => true, 'data' => ['type' => 'safety_round', 'networkId' => 'net1']])
        ->and($push)->not->toHaveKeys(['title', 'body', 'sound'])
        ->and(safetyPushes($amira))->toBe([]);
});

it('asks a phone that went quiet to open Nemchiw again', function () {
    $amira = safetyPhone();

    event(new SafetyNudgeDue($amira->id, 'net1'));

    expect(safetyPushes($amira)[0])->toMatchArray([
        'title' => 'Open Nemchiw to keep your group informed',
        'data' => ['type' => 'safety_nudge', 'networkId' => 'net1'],
    ]);
});

it('rings for danger, tells of a solve, and stays silent for the rest', function () {
    [$momen, $amira] = [safetyPhone(), safetyPhone('fr')];
    $event = fn (int $kind) => new SafetyEventStored('net1', $kind, 'ZXZlbnQ=', [$momen->id, $amira->id], 'Amira', 'Yasmine');

    event($event(1));
    event($event(3));
    event($event(6));

    [$raised, $request, $solved] = safetyPushes($momen);
    expect($raised)->toMatchArray([
        'title' => 'Amira needs help', 'body' => 'Yasmine raised danger. Open for what to do.',
        'priority' => 'high', 'sound' => 'default', 'interruptionLevel' => 'time-sensitive', 'channelId' => 'danger',
        'data' => ['type' => 'safety_event', 'networkId' => 'net1', 'event' => 'ZXZlbnQ=', 'kind' => '1'],
    ])
        ->and($request)->toMatchArray(['_contentAvailable' => true, 'data' => ['type' => 'safety_event', 'networkId' => 'net1', 'event' => 'ZXZlbnQ=', 'kind' => '3']])
        ->and($request)->not->toHaveKeys(['title', 'sound'])
        ->and($solved)->toMatchArray(['title' => 'Danger solved for Amira', 'channelId' => 'default'])
        ->and($solved)->not->toHaveKey('interruptionLevel')
        ->and(safetyPushes($amira)[0]['title'])->toBe('Amira a besoin d\'aide');
});

it('says it in the target\'s gender in Darija', function () {
    $momen = safetyPhone('ar');

    event(new SafetyEventStored('net1', 1, 'ZXZlbnQ=', [$momen->id], 'أميرة', 'ياسمين', 'female'));
    event(new SafetyEventStored('net1', 1, 'ZXZlbnQ=', [$momen->id], 'أنس', 'ياسمين', 'male'));

    [$her, $him] = safetyPushes($momen);
    expect($her['title'])->toBe('أميرة تحتاج معاونة')
        ->and($him['title'])->toBe('أنس يحتاج معاونة')
        ->and($her['body'])->toBe('تنبيه خطر من ياسمين. حلّ باش تعرف شنوّة تعمل.');
});

it('tells the group someone is lost, says who found them, and sends the path silently', function () {
    [$momen, $anas] = [safetyPhone(), safetyPhone('ar')];
    $event = fn (int $kind, ?string $gender = null) => new SafetyEventStored('net1', $kind, 'ZXZlbnQ=', [$momen->id, $anas->id], 'Amira', $kind === 8 ? 'Momen' : 'Amira', $gender);

    event($event(7, 'female'));
    event($event(9, 'female'));
    event($event(8, 'female'));

    [$lost, $path, $found] = safetyPushes($momen);
    expect($lost)->toMatchArray([
        'title' => 'Amira is lost', 'body' => 'Open Group safety to see where to look first.',
        'priority' => 'high', 'interruptionLevel' => 'time-sensitive', 'channelId' => 'danger',
        'data' => ['type' => 'safety_event', 'networkId' => 'net1', 'event' => 'ZXZlbnQ=', 'kind' => '7'],
    ])
        ->and($path)->toMatchArray(['_contentAvailable' => true, 'data' => ['type' => 'safety_event', 'networkId' => 'net1', 'event' => 'ZXZlbnQ=', 'kind' => '9']])
        ->and($path)->not->toHaveKeys(['title', 'sound'])
        ->and($found)->toMatchArray(['title' => 'Momen found Amira', 'channelId' => 'default'])
        ->and(safetyPushes($anas)[0]['title'])->toBe('Amira ضايعة');
});

it('asks the people already in to fetch the list again, silently', function () {
    [$anas, $fathi] = [safetyPhone(), safetyPhone()];

    event(new SafetyRosterChanged('net1', [$anas->id]));

    expect(safetyPushes($anas)[0])->toMatchArray(['_contentAvailable' => true, 'priority' => 'high', 'data' => ['type' => 'safety_roster', 'networkId' => 'net1']])
        ->and(safetyPushes($anas)[0])->not->toHaveKeys(['title', 'body', 'sound', 'channelId'])
        ->and(safetyPushes($fathi))->toBe([]);
});
