<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\CreditsExpiring;
use Modules\Shared\Events\PaymentDecided;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

function payerPhone(string $locale = 'en'): User
{
    $user = User::factory()->create(['first_name' => 'Momen']);
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'android', 'locale' => $locale, 'last_seen_at' => now()]);

    return $user;
}

function pushesTo(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

it('says when credits are added or a receipt is rejected', function () {
    $momen = payerPhone();

    event(new PaymentDecided($momen->id, 'pay1', 'accepted', 'credits', credits: 8, balance: 10));
    event(new PaymentDecided($momen->id, 'pay2', 'rejected', 'credits', credits: 8));

    expect(array_map(fn ($p) => [$p['title'], $p['body'], $p['data']], pushesTo($momen)))->toBe([
        ['8 credits added', 'You have 10 credits. Thank you.', ['type' => 'credits', 'screen' => 'tab']],
        ["We couldn't confirm your payment", 'See why and send a new receipt.', ['type' => 'credits', 'screen' => 'buy']],
    ]);
});

it('warns before credits expire, on the Tunis calendar', function () {
    $momen = payerPhone();

    event(new CreditsExpiring($momen->id, 4, '2026-12-12T10:00:00.000Z'));

    expect(pushesTo($momen)[0])->toMatchArray([
        'title' => '4 credits expire on 12 December',
        'body' => 'Use them for a trip before then.',
        'data' => ['type' => 'credits', 'screen' => 'tab'],
    ]);
});
