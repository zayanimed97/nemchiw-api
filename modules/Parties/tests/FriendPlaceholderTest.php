<?php

use Illuminate\Support\Facades\Event;
use Modules\Identity\Models\User;
use Modules\Parties\Actions\Friends;
use Modules\Parties\Models\FriendRequest;
use Modules\Shared\Events\ContactConfirmed;
use Modules\Shared\Events\FriendRequestChanged;
use Modules\Shared\Support\ContactHash;

beforeEach(fn () => config(['parties.contact_key' => 'test-key']));

function askContact($test, User $from, string $contact): string
{
    return partyAs($test, $from)->postJson('/api/v1/me/friend-requests', ['contact' => $contact])->assertCreated()->json('id');
}

it('delivers a placeholder request when the contact is confirmed', function () {
    $a = User::factory()->create(['first_name' => 'Amira']);
    $id = askContact($this, $a, '+21698765432');
    $b = User::factory()->create();
    Event::fake([FriendRequestChanged::class]);

    event(new ContactConfirmed($b->id, ContactHash::of('+21698765432')));

    $row = FriendRequest::query()->findOrFail($id);
    expect($row->to_id)->toBe($b->id)->and($row->contact_hash)->toBeNull()->and($row->contact_masked)->toBeNull();
    Event::assertDispatched(FriendRequestChanged::class, fn ($e) => $e->change === 'requested' && $e->toId === $b->id && $e->fromId === $a->id);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming.0.id', $id)
        ->assertJsonPath('incoming.0.from.firstName', 'Amira');
});

it('drops a placeholder for the sender\'s own contact', function () {
    $a = User::factory()->create();
    askContact($this, $a, '+21698765432');

    event(new ContactConfirmed($a->id, ContactHash::of('+21698765432')));

    expect(FriendRequest::query()->count())->toBe(0);
});

it('drops a placeholder when they are already friends', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    askContact($this, $a, '+21698765432');
    app(Friends::class)->add($a->id, $b->id, ['kind' => 'added']);
    Event::fake([FriendRequestChanged::class]);

    event(new ContactConfirmed($b->id, ContactHash::of('+21698765432')));

    expect(FriendRequest::query()->count())->toBe(0);
    Event::assertNotDispatched(FriendRequestChanged::class);
});

it('drops a placeholder when the user already asked that sender', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    askContact($this, $a, '+21698765432');
    partyAs($this, $b)->postJson('/api/v1/me/friend-requests', ['userId' => $a->id]);

    event(new ContactConfirmed($b->id, ContactHash::of('+21698765432')));

    expect(FriendRequest::query()->count())->toBe(1)->and(FriendRequest::query()->first()->from_id)->toBe($b->id);
});

it('is safe to run twice', function () {
    $a = User::factory()->create();
    $id = askContact($this, $a, '+21698765432');
    $b = User::factory()->create();
    Event::fake([FriendRequestChanged::class]);

    event(new ContactConfirmed($b->id, ContactHash::of('+21698765432')));
    event(new ContactConfirmed($b->id, ContactHash::of('+21698765432')));

    expect(FriendRequest::query()->count())->toBe(1)->and(FriendRequest::query()->findOrFail($id)->to_id)->toBe($b->id);
    Event::assertDispatchedTimes(FriendRequestChanged::class, 1);
});
