<?php

use Carbon\CarbonImmutable;
use Modules\Centres\Models\Centre;
use Modules\Safety\Actions\StoreStatuses;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-10-10 21:00', 'Africa/Tunis')));

/** Store what a phone carried, as the upload endpoint would. */
function carried(SafetyNetwork $network, string $viaUserId, int $index, array $status): void
{
    app(StoreStatuses::class)($network, $viaUserId, [safetyEntry($network, $index, $status)]);
}

function updateText(SafetyNetwork $network, string $userId, string $locale = 'en'): string
{
    $message = app(UpdateComposer::class)->forMember(NetworkState::load($network, CarbonImmutable::now()), $userId, $locale);

    return SafetyMessage::render($message['template'], $locale, $message['params']);
}

it('writes frame 11: low battery, no signal, at camp, two people to call', function () {
    [$network, $momen, [$amira, $anas]] = safetyTrip($this, 2, ['title' => 'Ain Draham camping trip']);
    $amira->update(['first_name' => 'Amira']);
    $anas->update(['first_name' => 'Anas']);
    SafetySetting::of($anas->id)->fill(['families_can_call' => true])->save();
    carried($network, $anas->id, 1, ['battery' => 9, 'hasData' => false, 'lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->subMinutes(4)->getTimestamp(), 'statusAt' => now()->subMinutes(4)->getTimestamp()]);
    carried($network, $anas->id, 2, ['battery' => 58, 'hasData' => true]);
    carried($network, $momen->id, 0, ['battery' => 70, 'hasData' => true, 'statusAt' => now()->subMinutes(2)->getTimestamp()]);

    $text = updateText($network, $amira->id);

    expect($text)->toContain('*Update on Amira*')
        ->toContain('Ain Draham camping trip')
        ->toContain("Last heard 4 min ago, through Anas's phone.")
        ->toContain('Battery 9%. No signal on their phone.')
        ->toContain('maps.google.com/?q=36.7800,8.6900, at the camp spot.')
        ->toContain('Group: 3 of 3 heard from in the last hour.')
        ->toContain('Reachable now: Momen (organiser) '.$momen->phone.' · Anas '.$anas->phone)
        ->not->toContain($amira->phone);
});

it('writes frame 13: nobody with signal for hours, the organiser maybe out of signal', function () {
    [$network, $momen, [$amira, $yasmine]] = safetyTrip($this, 2);
    $yasmine->update(['first_name' => 'Yasmine']);
    $this->travelTo(CarbonImmutable::parse('2026-10-10 18:50', 'Africa/Tunis'));
    carried($network, $yasmine->id, 1, ['battery' => 41, 'lat' => 36.80, 'lng' => 8.71, 'accuracyM' => 30, 'positionAt' => now()->getTimestamp()]);
    $this->travelTo(CarbonImmutable::parse('2026-10-10 21:00', 'Africa/Tunis'));

    $text = updateText($network, $amira->id);

    expect($text)->toContain('Last heard 2 h 10 min ago (18:50), through Yasmine\'s phone.')
        ->toContain('Nobody in the group has had signal since 18:50.')
        ->toContain('km from the camp spot')
        ->toContain('To call: Momen (organiser) '.$momen->phone.', may be out of signal')
        ->not->toContain('Reachable now');
});

it('never lists a camper who did not agree to be called, nor the camper themself', function () {
    [$network, , [$amira, $anas]] = safetyTrip($this);
    SafetySetting::of($amira->id)->fill(['families_can_call' => true])->save();
    carried($network, $amira->id, 1, ['hasData' => true]);
    carried($network, $anas->id, 2, ['hasData' => true]);

    $state = NetworkState::load($network, CarbonImmutable::now());

    expect(collect($state->reachable($amira->id))->pluck('firstName')->all())->not->toContain($anas->first_name)
        ->and(collect($state->reachable($amira->id))->where('organiser', false)->all())->toBe([]);
});

it('says not heard yet before any status arrived', function () {
    [$network, , [$amira]] = safetyTrip($this, 1);
    $amira->update(['first_name' => 'Amira']);

    expect(updateText($network, $amira->id))->toContain("Not heard from Amira's phone yet.");
});

it('gives the centre’s public number on a stay', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 10:00', 'Africa/Tunis'));
    [$booking, $amiraToken] = acceptedStay($this);
    Centre::query()->whereKey($booking->centre_id)->update(['phone' => '+21671000000']);
    $this->travelTo(CarbonImmutable::parse('2026-11-06 21:00', 'Africa/Tunis'));
    $this->withToken($amiraToken)->postJson("/api/v1/bookings/{$booking->id}/scan", ['code' => stayCode($booking)])->assertOk();
    $network = SafetyNetwork::query()->sole();

    expect(updateText($network, $booking->leader_id))->toContain('(centre) +21671000000, may be out of signal')
        ->toContain('Stay ends');
});

it('writes every line in Darija and French', function () {
    [$network, , [$amira, $anas]] = safetyTrip($this);
    carried($network, $anas->id, 1, ['battery' => 9, 'lat' => 36.78, 'lng' => 8.69, 'accuracyM' => 20, 'positionAt' => now()->getTimestamp()]);

    foreach (['ar', 'fr'] as $locale) {
        expect(updateText($network, $amira->id, $locale))->not->toContain('safety::')->not->toMatch('/:[a-z_]+/u');
    }
});
