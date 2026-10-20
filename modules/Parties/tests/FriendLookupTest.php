<?php

use Modules\Identity\Models\User;
use Modules\Parties\Actions\Friends;
use Modules\Parties\Models\FriendRequest;

it('finds a person by full phone and never echoes it', function () {
    $me = User::factory()->create();
    User::factory()->withPhone('+21622345678')->create(['first_name' => 'Amine']);

    $r = partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '+216 22 345 678'])
        ->assertOk()->assertJsonPath('person.firstName', 'Amine')->assertJsonPath('blocked', null);

    expect($r->getContent())->not->toContain('22345678')->and($r->getContent())->not->toContain('+216');
});

it('says self, friend and requested', function () {
    $me = User::factory()->withPhone('+21622000001')->create();
    $amine = User::factory()->withPhone('+21622345678')->create();
    $sami = User::factory()->withPhone('+21622999999')->create();

    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22000001'])->assertJsonPath('blocked', 'self');

    app(Friends::class)->add($me->id, $amine->id, ['kind' => 'added']);
    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22345678'])->assertJsonPath('blocked', 'friend');

    FriendRequest::create(['from_id' => $me->id, 'to_id' => $sami->id, 'state' => FriendRequest::PENDING]);
    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22999999'])->assertJsonPath('blocked', 'requested');
});

it('answers 404 for nobody', function () {
    $me = User::factory()->create();

    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22345678'])
        ->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('counts against the party lookup limit', function () {
    config(['parties.lookups_per_hour' => 2]);
    $me = User::factory()->create();

    foreach (range(1, 2) as $i) {
        partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22345678'])->assertNotFound();
    }
    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => '22345678'])
        ->assertStatus(429)->assertJsonPath('code', 'lookup_limited');
});

it('accepts contacts as long as the party lookup and friend requests do', function () {
    $me = User::factory()->create();
    $long = str_repeat('a', 240).'@example.com';

    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => $long])->assertNotFound();
    partyAs($this, $me)->postJson('/api/v1/me/friends/lookup', ['contact' => $long.'xxxxxxxxxx'])->assertStatus(422);
});
