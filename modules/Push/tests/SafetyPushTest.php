<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\SafetyNudgeDue;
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
