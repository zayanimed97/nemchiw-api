<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Modules\Centres\Models\Centre;
use Modules\Identity\Models\User;
use Modules\Safety\Actions\JoinNetwork;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Shared\Events\SafetyRosterChanged;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('creates a network at the first scan with the organiser at index 0', function () {
    $request = TripRequestFactory::new()->accepted()->create();

    scan($this, $request, codeFor($request))->assertOk();

    $network = SafetyNetwork::query()->sole();
    expect($network->kind)->toBe('trip')
        ->and($network->subject_id)->toBe($request->trip_id)
        ->and($network->organiser_id)->toBe($request->trip->organiser_id)
        ->and($network->ends_at->equalTo($request->trip->ends_at->copy()->addHours(2)))->toBeTrue()
        ->and(strlen(base64_decode($network->key, true)))->toBe(32);
    expect(SafetyMember::query()->orderBy('member_index')->pluck('user_id', 'member_index')->all())
        ->toBe([0 => $request->trip->organiser_id, 1 => $request->leader_id]);
});

it('adds a later scan with the next free index and keeps the key', function () {
    $trip = TripFactory::new()->create();
    $first = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    $second = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $first, codeFor($first))->assertOk();
    $key = SafetyNetwork::query()->sole()->key;

    scan($this, $second, codeFor($second))->assertOk();

    expect(SafetyNetwork::query()->sole()->key)->toBe($key)
        ->and(SafetyMember::query()->where('user_id', $second->leader_id)->value('member_index'))->toBe(2);
});

it('creates a stay network with the centre manager as organiser', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis'));
    [$booking, $amiraToken, $hedi] = acceptedStay($this);
    $this->travelTo(CarbonImmutable::parse('2026-11-06 15:00', 'Africa/Tunis'));
    Centre::query()->whereKey($booking->centre_id)->update(['checkout_by' => '11:00']);

    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();

    $network = SafetyNetwork::query()->sole();
    expect($network->kind)->toBe('stay')
        ->and($network->organiser_id)->toBe($hedi->id)
        // Check-out Sun 8 Nov at 11:00 Tunis, plus 2 h.
        ->and($network->ends_at->equalTo(CarbonImmutable::parse('2026-11-08 13:00', 'Africa/Tunis')))->toBeTrue();
    expect(SafetyMember::query()->where('user_id', $hedi->id)->value('member_index'))->toBe(0)
        ->and(SafetyMember::query()->where('user_id', $booking->leader_id)->value('member_index'))->toBe(1);
});

it('lists only my open networks, with the key', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    scan($this, $request, codeFor($request))->assertOk();
    $other = TripRequestFactory::new()->accepted()->create();
    scan($this, $other, codeFor($other))->assertOk();
    $leader = User::find($request->leader_id);

    $res = $this->withToken(tokenFor($leader))->getJson('/api/v1/safety/networks')->assertOk();

    expect($res->json('data'))->toHaveCount(1);
    $network = $res->json('data.0');
    expect($network['kind'])->toBe('trip')
        ->and($network['subjectId'])->toBe($request->trip_id)
        ->and($network['myIndex'])->toBe(1)
        ->and($network['place'])->toBe(['lat' => 36.78, 'lng' => 8.69])
        ->and($network['key'])->toBe(SafetyNetwork::query()->where('subject_id', $request->trip_id)->sole()->key)
        ->and($network['members'])->toBe([
            ['index' => 0, 'userId' => $request->trip->organiser_id, 'firstName' => User::find($request->trip->organiser_id)->first_name, 'role' => 'organiser', 'firstAid' => false, 'medical' => User::find($request->trip->organiser_id)->medical_info],
            ['index' => 1, 'userId' => $leader->id, 'firstName' => $leader->first_name, 'role' => 'camper', 'firstAid' => false, 'medical' => $leader->medical_info],
        ]);
    expect($res->json('serverTime'))->toBeString();

    $this->withToken(tokenFor(tripReady()))->getJson('/api/v1/safety/networks')->assertOk()->assertJsonPath('data', []);

    $this->travelTo($request->trip->ends_at->copy()->addHours(2)->addMinute());
    $this->withToken(tokenFor($leader))->getJson('/api/v1/safety/networks')->assertOk()->assertJsonPath('data', []);
});

it('never repeats an index when the same subject is joined twice', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    scan($this, $request, codeFor($request))->assertOk();

    app(JoinNetwork::class)('trip', $request->trip_id);
    app(JoinNetwork::class)('trip', $request->trip_id);

    expect(SafetyMember::query()->count())->toBe(2)
        ->and(SafetyMember::query()->pluck('member_index')->unique()->count())->toBe(2);
});

it('gives every member the medical notes and first aid of the group, and only their own secret', function () {
    [$network, $organiser, [$amira, $anas]] = safetyTrip($this, 2);
    $amira->update(['medical_info' => ['note' => 'I have diabetes, get me my shot if I faint']]);
    $anas->update(['skills' => ['firstAid', 'hiking'], 'medical_info' => ['note' => null]]);
    $organiser->update(['medical_info' => null]);

    $mine = $this->withToken(tokenFor($amira))->getJson('/api/v1/safety/networks')->assertOk()->json('data.0');
    $his = $this->withToken(tokenFor($anas))->getJson('/api/v1/safety/networks')->assertOk()->json('data.0');

    $byIndex = collect($mine['members'])->keyBy('index');
    expect($byIndex[1]['medical'])->toBe(['note' => 'I have diabetes, get me my shot if I faint'])
        ->and($byIndex[2]['medical'])->toBe(['note' => null])
        ->and($byIndex[0]['medical'])->toBeNull()
        ->and($byIndex[2]['firstAid'])->toBeTrue()
        ->and($byIndex[1]['firstAid'])->toBeFalse();
    expect(strlen(base64_decode($mine['memberSecret'], true)))->toBe(32)
        ->and($mine['memberSecret'])->not->toBe($his['memberSecret'])
        ->and($mine['memberSecret'])->toBe(SafetyMember::query()->where(['network_id' => $network->id, 'user_id' => $amira->id])->sole()->secret);
});

it('gives members who joined before secrets existed one at the next refresh', function () {
    [$network, , [$amira]] = safetyTrip($this, 1);
    SafetyMember::query()->where('user_id', $amira->id)->update(['secret' => null]);

    $secret = $this->withToken(tokenFor($amira))->getJson('/api/v1/safety/networks')->assertOk()->json('data.0.memberSecret');

    expect(strlen(base64_decode($secret, true)))->toBe(32);
});

// Field test 2026-11-14: Fathi joined while Anas's app was closed, and Anas's phone never learnt his name.
it('tells the people already in when someone joins, not the newcomer', function () {
    Event::fake([SafetyRosterChanged::class]);
    $trip = TripFactory::new()->create();
    $first = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    $second = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $first, codeFor($first))->assertOk();
    Event::fake([SafetyRosterChanged::class]);

    scan($this, $second, codeFor($second))->assertOk();

    $network = SafetyNetwork::query()->sole();
    Event::assertDispatched(SafetyRosterChanged::class, fn (SafetyRosterChanged $e) => $e->networkId === $network->id
        && collect($e->userIds)->sort()->values()->all() === collect([$trip->organiser_id, $first->leader_id])->sort()->values()->all());
});

it('tells nobody when nobody new joined', function () {
    $trip = TripFactory::new()->create();
    $first = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $first, codeFor($first))->assertOk();
    Event::fake([SafetyRosterChanged::class]);

    app(JoinNetwork::class)('trip', $trip->id);

    Event::assertNotDispatched(SafetyRosterChanged::class);
});
