<?php

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('starts with sharing and messages on, the families question unanswered, Darija', function () {
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => ['name' => 'Mama', 'phone' => '+21698000000']]);

    $this->withToken(tokenFor($amira))->getJson('/api/v1/safety/settings')->assertOk()->assertExactJson([
        'sharing' => true,
        'messageContact' => true,
        'familiesCanCall' => null,
        'contact' => ['name' => 'Mama', 'phone' => '+21698000000', 'locale' => 'ar', 'state' => null],
    ]);
});

it('changes each setting on its own', function () {
    $amira = tripReady();
    $token = tokenFor($amira);

    $this->withToken($token)->patchJson('/api/v1/safety/settings', ['familiesCanCall' => true])->assertOk()->assertJsonPath('familiesCanCall', true);
    $this->withToken($token)->patchJson('/api/v1/safety/settings', ['sharing' => false])->assertOk()->assertJsonPath('sharing', false);
    $this->withToken($token)->patchJson('/api/v1/safety/settings', ['messageContact' => false])->assertOk()->assertJsonPath('messageContact', false);
    $res = $this->withToken($token)->patchJson('/api/v1/safety/settings', ['contactLocale' => 'fr'])->assertOk();

    expect($res->json())->toMatchArray(['sharing' => false, 'messageContact' => false, 'familiesCanCall' => true])
        ->and($res->json('contact.locale'))->toBe('fr');
});

it('refuses a language it cannot write', function () {
    $this->withToken(tokenFor(tripReady()))->patchJson('/api/v1/safety/settings', ['contactLocale' => 'de'])->assertStatus(422);
});

it('links a new emergency contact and waits for them to say yes', function () {
    $amira = tripReady(['emergency_contact' => null]);

    $this->withToken(tokenFor($amira))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();

    expect(DB::table('safety_links')->where('user_id', $amira->id)->where('kind', 'emergency')->value('phone'))->toBe('+21698000000')
        ->and(DB::table('safety_recipients')->where('phone', '+21698000000')->value('state'))->toBe('pending');
    $this->withToken(tokenFor($amira))->getJson('/api/v1/safety/settings')->assertJsonPath('contact.state', 'pending');
});

it('does not ask again when the same contact is saved again', function () {
    $amira = tripReady(['emergency_contact' => null]);
    $token = tokenFor($amira);
    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();
    DB::table('safety_recipients')->where('phone', '+21698000000')->update(['state' => 'confirmed']);

    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Maman', 'phone' => '+21698000000']])->assertOk();

    expect(DB::table('safety_recipients')->where('phone', '+21698000000')->value('state'))->toBe('confirmed')
        ->and(DB::table('safety_links')->where('user_id', $amira->id)->value('name'))->toBe('Maman');
});

it('links contacts set before this slice at the first scan', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    $leader = User::find($request->leader_id);

    scan($this, $request, codeFor($request))->assertOk();

    expect(DB::table('safety_links')->where('user_id', $leader->id)->value('phone'))->toBe($leader->emergency_contact['phone'])
        ->and(DB::table('safety_recipients')->where('phone', $leader->emergency_contact['phone'])->value('state'))->toBe('pending');
});

it('takes settings by POST as well, which is what the app sends', function () {
    $this->withToken(tokenFor(tripReady()))->postJson('/api/v1/safety/settings', ['familiesCanCall' => false])->assertOk()->assertJsonPath('familiesCanCall', false);
});
