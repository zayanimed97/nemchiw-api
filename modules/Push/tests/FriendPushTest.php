<?php

use Illuminate\Support\Facades\Http;
use Modules\Identity\Models\User;
use Modules\Push\Models\PushToken;
use Modules\Shared\Events\FriendRequestChanged;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

function friendPerson(string $name): User
{
    $user = User::factory()->create(['first_name' => $name]);
    PushToken::query()->create(['user_id' => $user->id, 'token' => "ExponentPushToken[{$user->id}]", 'platform' => 'android', 'locale' => 'en', 'last_seen_at' => now()]);

    return $user;
}

function friendPushes(User $user): array
{
    return Http::recorded()->flatMap(fn ($pair) => $pair[0]->data())->where('to', "ExponentPushToken[{$user->id}]")->values()->all();
}

it('tells the receiver who wants to be friends', function () {
    $hamza = friendPerson('Hamza');
    $amine = friendPerson('Amine');

    event(new FriendRequestChanged('req1', $hamza->id, $amine->id, 'requested'));

    expect(friendPushes($amine))->toHaveCount(1);
    expect(friendPushes($amine)[0])->toMatchArray(['title' => 'Hamza wants to be friends', 'data' => ['type' => 'friend_request', 'requestId' => 'req1']]);
    expect(friendPushes($hamza))->toBe([]);
});

it('tells the sender when the request is accepted', function () {
    $hamza = friendPerson('Hamza');
    $amine = friendPerson('Amine');

    event(new FriendRequestChanged('req1', $hamza->id, $amine->id, 'accepted'));

    expect(friendPushes($hamza))->toHaveCount(1);
    expect(friendPushes($hamza)[0])->toMatchArray(['title' => 'You and Amine are friends now', 'data' => ['type' => 'friend', 'userId' => $amine->id]]);
    expect(friendPushes($amine))->toBe([]);
});

it('sends nothing for a decline or a placeholder', function () {
    $hamza = friendPerson('Hamza');
    $amine = friendPerson('Amine');

    event(new FriendRequestChanged('req1', $hamza->id, $amine->id, 'declined'));
    event(new FriendRequestChanged('req2', $hamza->id, null, 'requested'));

    Http::assertNothingSent();
});
