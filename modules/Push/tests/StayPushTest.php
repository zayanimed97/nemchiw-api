<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\StayReminderDue;
use Modules\Shared\Events\StayReviewInviteDue;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis'));
});

function stayPhone(User $user): void
{
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'android', 'locale' => 'en', 'last_seen_at' => now()]);
}

function stayPushes(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

it('tells the centre about a request and the camper about the answer', function () {
    [, $hedi, $camping, $cabin] = pins();
    $amira = tripReady(['first_name' => 'Amira']);
    stayPhone($hedi);
    stayPhone($amira);

    $id = $this->withToken(tokenFor($amira))->postJson('/api/v1/centres/pins-de-tabarka/bookings', stayAsk($cabin->id, $camping->id))->json('booking.id');
    $this->withToken(tokenFor($hedi))->postJson("/api/v1/bookings/{$id}/accept", [
        'lines' => [['optionId' => $cabin->id, 'quantity' => 1], ['optionId' => $camping->id, 'quantity' => 2]], 'extras' => [],
    ])->assertOk();

    expect(stayPushes($hedi))->toHaveCount(1)
        ->and(stayPushes($hedi)[0]['title'])->toBe('New stay request · Test centre')
        ->and(stayPushes($hedi)[0]['body'])->toBe('Amira asks for 6 people, 2 nights')
        ->and(stayPushes($amira))->toHaveCount(1)
        ->and(stayPushes($amira)[0]['title'])->toBe('Your stay is accepted · Test centre')
        ->and(stayPushes($amira)[0]['data']['type'])->toBe('message');
});

it('reminds the camper the evening before', function () {
    [$booking] = acceptedStay($this);
    $amira = User::find($booking->leader_id);
    stayPhone($amira);

    event(new StayReminderDue($booking->id));

    expect(stayPushes($amira)[0])->toMatchArray(['title' => 'Tomorrow · Test centre', 'data' => ['type' => 'stay', 'bookingId' => $booking->id]]);
});

it('invites a review the morning after check-out', function () {
    $amira = tripReady();
    stayPhone($amira);

    event(new StayReviewInviteDue($amira->id, 'b1', ['en' => 'Pins de Tabarka']));

    expect(stayPushes($amira)[0])->toMatchArray(['title' => 'Welcome back from Pins de Tabarka', 'data' => ['type' => 'stay_review', 'bookingId' => 'b1']]);
});
