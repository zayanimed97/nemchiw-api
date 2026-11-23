<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Shared\Events\OutingStarted;

beforeEach(function () {
    // End times are compared to the second: the clock must not tick between request and check.
    $this->freezeTime();
    useOutingKeys();
    $this->key = random_bytes(32);
    $this->leader = outingPhone(tripReady(['first_name' => 'Anas']));
    $this->id = outingId($this->leader);
    $this->khalil = outingPhone(tripReady(['first_name' => 'Khalil']));
    $this->t = now()->getTimestamp();
});

/** The leader's own two events: they join, then add themselves at index 0. */
function leaderStart($test): array
{
    return [joinEvent($test->id, $test->key, $test->leader, $test->t), memberEvent($test->id, $test->key, $test->leader, $test->leader, 0, $test->t + 1)];
}

it('creates the outing network from the leader\'s first sync, with no organiser', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();

    $network = SafetyNetwork::query()->findOrFail($this->id);
    expect($network->kind)->toBe('outing')
        ->and($network->organiser_id)->toBeNull()
        ->and($network->ends_at->getTimestamp())->toBe(now()->addDay()->addHours(2)->getTimestamp());

    $this->withToken(tokenFor($this->leader['user']))->getJson('/api/v1/safety/networks')->assertOk()
        ->assertJsonPath('data.0.kind', 'outing')
        ->assertJsonPath('data.0.myIndex', 0)
        ->assertJsonPath('data.0.members.0.role', 'camper')
        ->assertJsonPath('data.0.outing.name', 'Zaghouan with the guys')
        ->assertJsonPath('data.0.outing.kind', 'camp')
        ->assertJsonPath('data.0.place.lat', 36.4)
        ->assertJsonPath('data.0.memberSecret', base64_encode($this->leader['secret']));
});

it('adds a friend from their own sync, once, even when the join is carried twice', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    $join = joinEvent($this->id, $this->key, $this->khalil, $this->t + 5);
    $member = memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6);

    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [$join, $member, $join])->assertOk();
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [$join, $member])->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->orderBy('member_index')->pluck('user_id', 'member_index')->all())
        ->toBe([0 => $this->leader['user']->id, 1 => $this->khalil['user']->id]);
});

it('keeps the first person on an index, and nobody twice', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    $sarra = outingPhone(tripReady(['first_name' => 'Sarra']));
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $this->khalil, $this->t + 5), memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6),
    ])->assertOk();
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $sarra, $this->t + 7),
        memberEvent($this->id, $this->key, $this->leader, $sarra, 1, $this->t + 8),
        memberEvent($this->id, $this->key, $this->leader, $this->khalil, 2, $this->t + 9),
    ])->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->pluck('user_id', 'member_index')->all())
        ->toBe([0 => $this->leader['user']->id, 1 => $this->khalil['user']->id]);
});

it('skips an under-18 pass, an expired pass, a banned person and a bad proof', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    $young = outingPhone(tripReady(['birth_date' => now()->subYears(17)->toDateString()]));
    $claimed = outingPhone(tripReady(), ['adult' => false]);
    $expired = outingPhone(tripReady(), ['expiresAt' => $this->t - 10]);
    $banned = outingPhone(tripReady());
    $banned['user']->forceFill(['banned_at' => now()])->save();
    $forged = outingPhone(tripReady());
    $forgedJoin = joinEvent($this->id, $this->key, array_merge($forged, ['sign' => sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())]), $this->t + 2);

    $events = [$forgedJoin, memberEvent($this->id, $this->key, $this->leader, $forged, 5, $this->t + 3)];
    foreach ([$young, $claimed, $expired, $banned] as $i => $phone) {
        $events[] = joinEvent($this->id, $this->key, $phone, $this->t + 2);
        $events[] = memberEvent($this->id, $this->key, $this->leader, $phone, $i + 1, $this->t + 3);
    }
    syncOuting($this, $this->leader['user'], $this->id, $this->key, $events)->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(1);
});

it('refuses someone with the key who was never added, and another key for a known outing', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();

    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [joinEvent($this->id, $this->key, $this->khalil, $this->t + 5)])->assertStatus(403);
    syncOuting($this, $this->leader['user'], $this->id, random_bytes(32), [])->assertStatus(403);
    $stranger = strtolower((string) Str::ulid());
    syncOuting($this, $this->khalil['user'], $stranger, $this->key, [])->assertStatus(403);

    expect(SafetyNetwork::query()->find($stranger))->toBeNull();
});

it('stops at 20 people', function () {
    $events = leaderStart($this);
    for ($i = 1; $i <= 20; $i++) {
        $phone = outingPhone(tripReady());
        $events[] = joinEvent($this->id, $this->key, $phone, $this->t + 2);
        $events[] = memberEvent($this->id, $this->key, $this->leader, $phone, $i, $this->t + 3 + $i);
    }
    syncOuting($this, $this->leader['user'], $this->id, $this->key, array_slice($events, 0, 50))->assertOk();
    syncOuting($this, $this->leader['user'], $this->id, $this->key, array_slice($events, 50))->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(20);
});

it('moves the end, ends it, removes and lets people leave', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $this->khalil, $this->t + 5), memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6),
    ])->assertOk();
    $later = now()->addDays(2)->startOfMinute();

    syncOuting($this, $this->leader['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->leader, 0, 'end:'.$later->utc()->format('Y-m-d\TH:i:s\Z'), $this->t + 10)])->assertOk();
    expect(SafetyNetwork::query()->find($this->id)->ends_at->getTimestamp())->toBe($later->copy()->addHours(2)->getTimestamp());

    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->khalil, 1, 'left', $this->t + 11)])->assertOk();
    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(1);

    syncOuting($this, $this->leader['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->leader, 0, 'ended', $this->t + 12)])->assertOk();
    expect(SafetyNetwork::query()->find($this->id)->ends_at->lessThanOrEqualTo(now()))->toBeTrue();
});

it('lets only the leader remove someone or move the end', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $this->khalil, $this->t + 5), memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6),
        outingChange($this->id, $this->key, $this->khalil, 1, 'removed:0', $this->t + 7),
        outingChange($this->id, $this->key, $this->khalil, 1, 'ended', $this->t + 8),
    ])->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(2)
        ->and(SafetyNetwork::query()->find($this->id)->ends_at->isFuture())->toBeTrue();

    syncOuting($this, $this->leader['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->leader, 0, 'removed:1', $this->t + 9)])->assertOk();
    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(1);
});

it('takes later events on the usual upload once registered', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    $this->withToken(tokenFor($this->leader['user']))->postJson("/api/v1/safety/{$this->id}/events", ['events' => [
        joinEvent($this->id, $this->key, $this->khalil, $this->t + 5), memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6),
    ]])->assertOk();

    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(2);
});

it('tells the leader\'s party once, when the outing is first created', function () {
    Event::fake([OutingStarted::class]);
    joinParty($this, makeParty($this, $this->leader['user']), $this->khalil['user']);

    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [])->assertOk();

    Event::assertDispatchedTimes(OutingStarted::class, 1);
    Event::assertDispatched(OutingStarted::class, fn (OutingStarted $e) => $e->recipientIds === [$this->khalil['user']->id] && $e->leaderName === 'Anas');
});

it('binds the outing to the leader: a friend uploading first doesn\'t become its leader (review C3)', function () {
    // Khalil has the QR (key, id, the leader's pass key) and data first.
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $this->khalil, $this->t), memberEvent($this->id, $this->key, $this->khalil, $this->khalil, 0, $this->t + 1),
    ])->assertStatus(403);
    // An id that isn't bound to the key sent is refused outright.
    $other = outingId($this->khalil);
    syncOuting($this, $this->khalil['user'], $other, $this->key, [], ['leaderKey' => base64_encode(random_bytes(32))])->assertStatus(403);
    expect(SafetyNetwork::query()->find($other))->toBeNull();

    // The real leader still starts it at index 0, and nobody can swap the leader's key afterwards.
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    expect(SafetyMember::query()->where(['network_id' => $this->id, 'member_index' => 0])->value('user_id'))->toBe($this->leader['user']->id);
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [], ['leaderKey' => base64_encode(random_bytes(32))])->assertStatus(403);
});

it('counts a change only when the right phone signed it (review C2)', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $this->khalil, $this->t + 5), memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6),
    ])->assertOk();
    $sarra = outingPhone(tripReady(['first_name' => 'Sarra']));

    // Index 0's MAC, but Khalil's signature: not the leader speaking.
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [
        outingChange($this->id, $this->key, $this->leader, 0, 'ended', $this->t + 7, $this->khalil),
        outingChange($this->id, $this->key, $this->leader, 0, 'removed:1', $this->t + 8, $this->khalil),
        joinEvent($this->id, $this->key, $sarra, $this->t + 9),
        memberEvent($this->id, $this->key, array_merge($this->leader, ['sign' => $this->khalil['sign']]), $sarra, 2, $this->t + 10),
    ])->assertOk();
    // Khalil's "left" signed by the leader is not Khalil leaving.
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->khalil, 1, 'left', $this->t + 11, $this->leader)])->assertOk();

    expect(SafetyNetwork::query()->find($this->id)->ends_at->greaterThan(now()))->toBeTrue()
        ->and(SafetyMember::query()->where('network_id', $this->id)->pluck('user_id', 'member_index')->all())
        ->toBe([0 => $this->leader['user']->id, 1 => $this->khalil['user']->id]);
});

it('keeps someone out after they leave or are removed, until they scan again (review C1)', function () {
    syncOuting($this, $this->leader['user'], $this->id, $this->key, leaderStart($this))->assertOk();
    $join = joinEvent($this->id, $this->key, $this->khalil, $this->t + 5);
    $member = memberEvent($this->id, $this->key, $this->leader, $this->khalil, 1, $this->t + 6);
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [$join, $member])->assertOk();
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [outingChange($this->id, $this->key, $this->leader, 0, 'removed:1', $this->t + 7)])->assertOk();

    // The old join and member events carried up again by another phone change nothing.
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [$join, $member])->assertOk();
    // Nor does the leader's phone answering that old join again.
    syncOuting($this, $this->leader['user'], $this->id, $this->key, [memberEvent($this->id, $this->key, $this->leader, $this->khalil, 2, $this->t + 8)])->assertOk();
    expect(SafetyMember::query()->where('network_id', $this->id)->count())->toBe(1);

    // A new scan, after the removal, brings him back with his new secret.
    $again = array_merge($this->khalil, ['secret' => random_bytes(32)]);
    syncOuting($this, $this->khalil['user'], $this->id, $this->key, [
        joinEvent($this->id, $this->key, $again, $this->t + 20), memberEvent($this->id, $this->key, $this->leader, $again, 3, $this->t + 21),
    ])->assertOk();
    $back = SafetyMember::query()->where(['network_id' => $this->id, 'user_id' => $this->khalil['user']->id])->sole();
    expect($back->member_index)->toBe(3)->and(base64_decode($back->secretOrNew()))->toBe($again['secret']);
});
