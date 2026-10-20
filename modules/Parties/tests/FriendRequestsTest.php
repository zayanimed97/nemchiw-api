<?php

use Illuminate\Support\Facades\Event;
use Modules\Identity\Models\User;
use Modules\Parties\Actions\Friends;
use Modules\Parties\Models\FriendRequest;
use Modules\Shared\Events\FriendRequestChanged;

function sendFriendRequest($test, User $from, array $body)
{
    return partyAs($test, $from)->postJson('/api/v1/me/friend-requests', $body);
}

it('sends a request and lists it on both sides', function () {
    $a = User::factory()->create(['first_name' => 'Amira']);
    $b = User::factory()->create(['first_name' => 'Momen']);

    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()
        ->assertJsonPath('to.firstName', 'Momen')->json('id');

    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertOk()
        ->assertJsonPath('incoming.0.id', $id)->assertJsonPath('incoming.0.from.firstName', 'Amira')
        ->assertJsonPath('incoming.0.tripsTogether', 0)->assertJsonPath('outgoing', []);
    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')
        ->assertJsonPath('outgoing.0.id', $id)->assertJsonPath('outgoing.0.to.firstName', 'Momen')
        ->assertJsonPath('outgoing.0.contactMasked', null)->assertJsonPath('incoming', []);
});

it('accepts and makes friends with reason added', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/accept")->assertNoContent();

    partyAs($this, $a)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $b->id)->assertJsonPath('data.0.reason.kind', 'added');
    partyAs($this, $b)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $a->id)->assertJsonPath('data.0.reason.kind', 'added');
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
});

it('declines silently', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/decline")->assertNoContent();

    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
    $r = partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing.0.id', $id);
    expect($r->json('outgoing.0'))->not->toHaveKey('state');
});

it('returns the existing request after a decline', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/decline")->assertNoContent();

    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()->assertJsonPath('id', $id);
    expect(FriendRequest::query()->count())->toBe(1);
});

it('accepts the reverse request', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    sendFriendRequest($this, $b, ['userId' => $a->id])->assertCreated()->assertJsonPath('id', $id)->assertJsonPath('to.id', $a->id);

    expect(FriendRequest::query()->count())->toBe(1)->and(FriendRequest::query()->first()->state)->toBe(FriendRequest::ACCEPTED);
    partyAs($this, $a)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $b->id);
    partyAs($this, $b)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $a->id);
});

it('refuses self and existing friends', function () {
    $a = User::factory()->withPhone('+21622000001')->create();
    $b = User::factory()->create();

    sendFriendRequest($this, $a, ['userId' => $a->id])->assertStatus(422)->assertJsonPath('code', 'self_friend');
    sendFriendRequest($this, $a, ['contact' => '22000001'])->assertStatus(422)->assertJsonPath('code', 'self_friend');

    app(Friends::class)->add($a->id, $b->id, ['kind' => 'party']);
    sendFriendRequest($this, $a, ['userId' => $b->id])->assertStatus(409)->assertJsonPath('code', 'already_friends');
});

it('lets the sender cancel', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$id}/cancel")->assertNoContent();

    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', []);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/accept")->assertNotFound();
});

it('forgets requests after 30 days', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    $this->travel(31)->days();

    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', []);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
    $new = sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()->json('id');
    expect($new)->not->toBe($id);
});

it('makes a placeholder for an unknown contact', function () {
    Event::fake([FriendRequestChanged::class]);
    $a = User::factory()->create();

    $r = sendFriendRequest($this, $a, ['contact' => '+216 22 345 678'])->assertCreated()->assertJsonPath('to', null);
    expect($r->json('contactMasked'))->not->toBeNull()->and($r->getContent())->not->toContain('22345678');

    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing.0.to', null);
    Event::assertNotDispatched(FriendRequestChanged::class);
});

it('resolves a contact to an account and notifies', function () {
    Event::fake([FriendRequestChanged::class]);
    $a = User::factory()->create();
    $b = User::factory()->withPhone('+21622345678')->create();

    sendFriendRequest($this, $a, ['contact' => '22345678'])->assertCreated()->assertJsonPath('to.id', $b->id);
    Event::assertDispatched(FriendRequestChanged::class, fn ($e) => $e->change === 'requested' && $e->toId === $b->id);
});

it('only lets the receiver answer', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $c = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');

    partyAs($this, $c)->postJson("/api/v1/friend-requests/{$id}/accept")->assertNotFound();
    partyAs($this, $c)->postJson("/api/v1/friend-requests/{$id}/decline")->assertNotFound();
    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$id}/accept")->assertNotFound();
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/cancel")->assertNotFound();
});

it('needs exactly one of userId and contact', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    sendFriendRequest($this, $a, [])->assertStatus(422);
    sendFriendRequest($this, $a, ['userId' => $b->id, 'contact' => '22345678'])->assertStatus(422);
});

it('hides a declined request once the pair become friends the other way', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $old = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$old}/decline")->assertNoContent();

    $new = sendFriendRequest($this, $b, ['userId' => $a->id])->assertCreated()->json('id');
    expect($new)->not->toBe($old);
    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$new}/accept")->assertNoContent();

    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', [])->assertJsonPath('incoming', []);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', [])->assertJsonPath('incoming', []);
    expect(FriendRequest::query()->find($old)->state)->toBe(FriendRequest::CANCELLED);
});

it('hides a pending request once the pair are friends by another route', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated();

    app(Friends::class)->add($a->id, $b->id, ['kind' => 'party']);

    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', []);
});

it('does not overwrite an accepted request with a decline or cancel', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/accept")->assertNoContent();

    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/decline")->assertNotFound();
    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$id}/cancel")->assertNotFound();
    expect(FriendRequest::query()->find($id)->state)->toBe(FriendRequest::ACCEPTED);
});

it('does not reopen a declined request after a cancel', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$id}/decline")->assertNoContent();
    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$id}/cancel")->assertNoContent();
    Event::fake([FriendRequestChanged::class]);

    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()->assertJsonPath('id', $id);

    expect(FriendRequest::query()->count())->toBe(1);
    Event::assertNotDispatched(FriendRequestChanged::class);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing.0.id', $id);
});

it('brings a cancelled request back without a second push', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $id = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    partyAs($this, $a)->postJson("/api/v1/friend-requests/{$id}/cancel")->assertNoContent();
    Event::fake([FriendRequestChanged::class]);

    $this->travel(29)->days();
    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()->assertJsonPath('id', $id);

    expect(FriendRequest::query()->count())->toBe(1);
    Event::assertNotDispatched(FriendRequestChanged::class);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming.0.id', $id);
});

it('accepts their request even when ours to them was withdrawn', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $mine = sendFriendRequest($this, $b, ['userId' => $a->id])->json('id');
    partyAs($this, $b)->postJson("/api/v1/friend-requests/{$mine}/cancel")->assertNoContent();
    $theirs = sendFriendRequest($this, $a, ['userId' => $b->id])->json('id');
    Event::fake([FriendRequestChanged::class]);

    sendFriendRequest($this, $b, ['userId' => $a->id])->assertCreated()->assertJsonPath('to.id', $a->id);

    expect(FriendRequest::query()->find($theirs)->state)->toBe(FriendRequest::ACCEPTED);
    Event::assertDispatchedTimes(FriendRequestChanged::class, 1);
    Event::assertDispatched(FriendRequestChanged::class, fn ($e) => $e->change === 'accepted');
    partyAs($this, $b)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $a->id);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', [])->assertJsonPath('outgoing', []);
});

it('counts sends by userId against the lookup limit', function () {
    config(['parties.lookups_per_hour' => 2]);
    $a = User::factory()->create();
    [$b, $c, $d] = User::factory()->count(3)->create()->all();

    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated();
    sendFriendRequest($this, $a, ['userId' => $c->id])->assertCreated();
    sendFriendRequest($this, $a, ['userId' => $d->id])->assertStatus(429)->assertJsonPath('code', 'lookup_limited');
});

it('restores a one-way friendship without a push', function () {
    $a = User::factory()->create();
    $b = User::factory()->create(['first_name' => 'Momen']);
    app(Friends::class)->add($a->id, $b->id, ['kind' => 'trip', 'place' => 'Chambi']);
    partyAs($this, $a)->postJson("/api/v1/me/friends/{$b->id}/remove")->assertNoContent();
    Event::fake([FriendRequestChanged::class]);

    sendFriendRequest($this, $a, ['userId' => $b->id])->assertCreated()->assertJsonPath('to.id', $b->id);

    Event::assertNotDispatched(FriendRequestChanged::class);
    partyAs($this, $a)->getJson('/api/v1/me/friends')->assertJsonPath('data.0.person.id', $b->id)
        ->assertJsonPath('data.0.reason', ['kind' => 'trip', 'place' => 'Chambi']);
    partyAs($this, $a)->getJson('/api/v1/me/friend-requests')->assertJsonPath('outgoing', []);
    partyAs($this, $b)->getJson('/api/v1/me/friend-requests')->assertJsonPath('incoming', []);
});
