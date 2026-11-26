<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\HandleInbound;
use Modules\Safety\Actions\SendMilestones;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;
use Modules\Shared\Events\UserBanned;
use Modules\Trips\Tests\Factories\TripFactory;
use Modules\Trips\Tests\Factories\TripRequestFactory;

it('keeps scans and profile edits working when WhatsApp is not configured', function () {
    config(['safety.channel' => 'whatsapp', 'otp.whatsapp.token' => '']);
    $this->travelTo('2026-10-10 10:00:00');
    $request = TripRequestFactory::new()->accepted()->create();

    scan($this, $request, codeFor($request))->assertOk();

    expect(SafetyNetwork::query()->count())->toBe(1);
    $this->withToken(tokenFor(User::find($request->leader_id)))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000007']])->assertOk();
});

it('gives the organiser the key once a request is accepted, before anyone scans', function () {
    $this->travelTo('2026-10-10 10:00:00');
    $request = TripRequestFactory::new()->create();
    $organiser = User::find($request->trip->organiser_id);

    $this->withToken(tokenFor($organiser))->postJson("/api/v1/requests/{$request->id}/accept")->assertOk();

    $this->withToken(tokenFor($organiser))->getJson('/api/v1/safety/networks')->assertJsonCount(1, 'data')->assertJsonPath('data.0.myIndex', 0);
    // S.2: only the organiser's own contact is asked (a danger alarm reaches them); no camper is written to yet.
    expect(SafetyMessage::query()->pluck('template')->all())->toBe(['contact_confirm']);
});

it('asks the organiser’s own contact once, for danger alarms (S.2), and never sends them scheduled updates', function () {
    [$network, $organiser] = runningTrip($this);
    expect(SafetyLink::query()->where(['user_id' => $organiser->id, 'kind' => 'emergency'])->exists())->toBeTrue();
    SafetyRecipient::query()->whereKey(SafetyLink::query()->where('user_id', $organiser->id)->value('phone'))->update(['state' => 'confirmed']);

    app(SendMilestones::class)(CarbonImmutable::parse('2026-10-10 11:00', 'Africa/Tunis'));
    app(SendMilestones::class)(CarbonImmutable::parse('2026-10-10 21:00', 'Africa/Tunis'));

    expect(SafetyMessage::query()->whereIn('template', ['arrived', 'evening'])->count())->toBe(4)
        ->and(SafetyMessage::query()->where('phone', SafetyLink::query()->where('user_id', $organiser->id)->value('phone'))->whereIn('template', ['arrived', 'evening', 'update'])->count())->toBe(0);
});

it('answers update with nothing about a camper who turned messages or sharing off', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    carried($network, $anas->id, 1, ['lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->getTimestamp()]);
    SafetySetting::of($amira->id)->fill(['message_contact' => false])->save();
    SafetySetting::of($anas->id)->fill(['sharing' => false])->save();

    app(HandleInbound::class)('+21698000000', 'update');
    app(HandleInbound::class)('+21698000001', 'update');

    expect(SafetyMessage::query()->where('template', 'update')->count())->toBe(0)
        ->and(SafetyMessage::query()->where('direction', 'out')->pluck('body')->join(' '))->not->toContain('maps.google.com');
});

it('sends no fresh update once the camper turned messages off', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    app(HandleInbound::class)('+21698000000', 'update');
    SafetySetting::of($amira->id)->fill(['message_contact' => false])->save();

    $this->travelTo(now()->addMinute());
    $this->withToken(tokenFor($anas))->postJson("/api/v1/safety/{$network->id}/statuses", ['entries' => [safetyEntry($network, 1)]])->assertOk();

    expect(SafetyMessage::query()->where('template', 'fresh_update')->count())->toBe(0);
});

it('keeps nothing but the fact when a status says sharing is off, and lists no number from it', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    SafetySetting::of($anas->id)->fill(['families_can_call' => true])->save();
    carried($network, $anas->id, 2, ['sharingOff' => true, 'hasData' => true, 'battery' => 50, 'lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->getTimestamp()]);

    $row = DB::table('safety_statuses')->where('member_index', 2)->sole();
    expect($row->battery)->toBeNull()->and($row->lat)->toBeNull()->and((bool) $row->has_data)->toBeFalse();
    expect(collect(NetworkState::load($network, CarbonImmutable::now())->reachable($amira->id))->where('organiser', false)->all())->toBe([]);
});

it('ends the network and stops writing when the trip is cancelled', function () {
    [$network, $organiser] = runningTrip($this, 1);

    $this->withToken(tokenFor($organiser))->postJson("/api/v1/trips/{$network->subject_id}/cancel", ['reason' => 'Not enough people this time.'])->assertOk();

    expect($network->fresh()->ends_at->lte(now()))->toBeTrue()
        ->and(app(SendMilestones::class)(CarbonImmutable::parse('2026-10-10 12:00', 'Africa/Tunis')))->toBe(0);
    $this->withToken(tokenFor($organiser))->getJson('/api/v1/safety/networks')->assertJsonPath('data', []);
});

it('takes a banned person out of the network and stops writing about them', function () {
    [$network, , [$amira]] = runningTrip($this, 1);

    event(new UserBanned($amira->id));

    expect(SafetyMember::query()->where('user_id', $amira->id)->exists())->toBeFalse()
        ->and(SafetyLink::query()->where('user_id', $amira->id)->exists())->toBeFalse();
});

it('says how old a position is when it is older than the status', function () {
    [$network, , [$amira, $anas]] = runningTrip($this);
    $this->travelTo(CarbonImmutable::parse('2026-10-10 15:00', 'Africa/Tunis'));
    carried($network, $anas->id, 1, ['lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->subHours(3)->getTimestamp()]);

    expect(updateText($network, $amira->id))->toContain('Last position at 12:00:')->not->toContain('Position:');
});

it('holds the closing line until morning', function () {
    [$network] = runningTrip($this, 1);
    $network->update(['ends_at' => CarbonImmutable::parse('2026-10-11 01:30', 'Africa/Tunis')->utc()]);

    $this->travelTo(CarbonImmutable::parse('2026-10-11 01:45', 'Africa/Tunis'));
    app(CloseEndedNetworks::class)();
    expect(SafetyMessage::query()->where('template', 'ended')->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-10-11 07:00', 'Africa/Tunis'));
    app(CloseEndedNetworks::class)();
    expect(SafetyMessage::query()->where('template', 'ended')->count())->toBe(1);
});

it('tells a confirmed number when another camper adds it', function () {
    [, , [$amira]] = runningTrip($this, 1);
    $sister = tripReady(['first_name' => 'Salma', 'emergency_contact' => null]);

    $this->withToken(tokenFor($sister))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();

    $notice = SafetyMessage::query()->where('template', 'contact_added')->sole();
    expect($notice->phone)->toBe('+21698000000')->and($notice->body)->toContain('Salma');
});

it('never sends an empty template parameter', function () {
    [$network, , [$amira]] = runningTrip($this, 1);
    $amira->update(['first_name' => 'Amira']);
    $network->update(['organiser_id' => null]);

    $message = app(UpdateComposer::class)->forMember(NetworkState::load($network->fresh(), CarbonImmutable::now()), $amira->id, 'en');

    expect(collect($message['params'])->filter(fn ($v) => $v === '')->keys()->all())->toBe([]);
});

it('understands the buttons as WhatsApp sends their labels', function (string $label, string $state) {
    runningTrip($this, 1);

    app(HandleInbound::class)('+21698000000', $label);

    $recipient = SafetyRecipient::query()->find('+21698000000');
    expect($state === 'paused' ? $recipient->paused_until !== null : $recipient->state === $state)->toBeTrue();
})->with([['Pause until morning', 'paused'], ['وقّف حتى الصباح', 'paused'], ['Stop', 'stopped']]);

it('answers the Update now button', function () {
    runningTrip($this, 1);

    app(HandleInbound::class)('+21698000000', 'Update now');

    expect(SafetyMessage::query()->where('template', 'update')->count())->toBe(1);
});

it('applies the first language pick to an existing contact link', function () {
    $amira = tripReady(['emergency_contact' => null]);
    $token = tokenFor($amira);
    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000005']])->assertOk();

    $this->withToken($token)->postJson('/api/v1/safety/settings', ['contactLocale' => 'fr'])->assertOk();

    expect(SafetyLink::query()->where('user_id', $amira->id)->value('locale'))->toBe('fr');
});

it('follows a trip contact changed after the network formed', function () {
    $this->travelTo('2026-10-10 10:00:00');
    $trip = TripFactory::new()->create(['contact_name' => 'Old', 'contact_phone' => '+21671000001', 'contact_locale' => 'ar']);
    $request = TripRequestFactory::new()->accepted()->forTrip($trip)->create();
    scan($this, $request, codeFor($request))->assertOk();

    $this->withToken(tokenFor(User::find($trip->organiser_id)))->postJson("/api/v1/trips/{$trip->id}", ['tripContact' => ['name' => 'New', 'phone' => '+21671000002', 'locale' => 'ar']])->assertOk();

    expect(SafetyLink::query()->where(['kind' => 'trip_contact', 'subject_id' => $trip->id])->value('phone'))->toBe('+21671000002')
        ->and(SafetyMessage::query()->where(['phone' => '+21671000002', 'template' => 'trip_contact_confirm'])->count())->toBe(1);
});
