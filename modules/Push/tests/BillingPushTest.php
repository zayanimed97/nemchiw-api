<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\InvoiceIssued;
use Modules\Shared\Events\InvoiceReminderDue;
use Modules\Shared\Events\PaymentDecided;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

function organiserPhone(string $locale = 'en'): User
{
    $user = User::factory()->create(['first_name' => 'Momen']);
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'android', 'locale' => $locale, 'last_seen_at' => now()]);

    return $user;
}

function billingPushes(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

it('sends the bill on the 1st', function () {
    $momen = organiserPhone();

    event(new InvoiceIssued($momen->id, 'inv1', '2026-03', 75000, '75', '2026-04-07T23:00:00.000Z'));

    expect(billingPushes($momen))->toHaveCount(1)
        ->and(billingPushes($momen)[0])->toMatchArray([
            'title' => 'Your March balance: 75 TND',
            'body' => 'Due by 8 April. Tap to pay.',
            'data' => ['type' => 'billing'],
        ]);
});

it('reminds two days before', function () {
    $momen = organiserPhone();

    event(new InvoiceReminderDue($momen->id, 'inv1', '2026-03', 24500, '24.5', '2026-04-07T23:00:00.000Z'));

    expect(billingPushes($momen)[0])->toMatchArray([
        'title' => '2 days left to pay 24.5 TND',
        'body' => 'Pay by 8 April to keep your trips listed.',
    ]);
});

it('says when a payment is accepted or rejected', function () {
    $momen = organiserPhone();

    event(new PaymentDecided($momen->id, 'pay1', 'accepted', ['2026-02', '2026-03']));
    event(new PaymentDecided($momen->id, 'pay2', 'rejected', ['2026-03']));

    expect(array_map(fn ($p) => [$p['title'], $p['body']], billingPushes($momen)))->toBe([
        ['Payment received. Thank you.', 'February + March is settled.'],
        ["We couldn't confirm your payment", 'See why and send a new receipt.'],
    ]);
});

it('writes Tunisian month names in Darija and French months in French', function (string $locale, string $title) {
    $momen = organiserPhone($locale);

    event(new InvoiceIssued($momen->id, 'inv1', '2026-03', 75000, '75', '2026-04-07T23:00:00.000Z'));

    expect(billingPushes($momen)[0]['title'])->toBe($title)
        ->and(billingPushes($momen)[0]['body'])->not->toContain(':');
})->with([
    ['ar', 'الحساب متاع مارس: 75 دينار'],
    ['fr', 'Ton solde de mars : 75 TND'],
]);
