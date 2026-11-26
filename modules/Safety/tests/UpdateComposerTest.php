<?php

use Carbon\CarbonImmutable;
use Modules\Centres\Models\Centre;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Services\NetworkState;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-10-10 21:00', 'Africa/Tunis')));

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

/** A trip starting at 21:10 with Amira and Anas; Amira arrived at the camp spot at 20:20. */
function arrivalTrip($test): array
{
    [$network, $momen, [$amira, $anas]] = safetyTrip($test, 2, ['title' => 'Ain Draham camping trip', 'starts_at' => now()->addMinutes(10), 'ends_at' => now()->addDay()]);
    $amira->update(['first_name' => 'Amira']);
    $anas->update(['first_name' => 'Anas']);
    $place = app(\Modules\Safety\Services\NetworkPlace::class)->of($network);
    $at = CarbonImmutable::parse('2026-10-10 20:20', 'Africa/Tunis')->getTimestamp();
    carried($network, $amira->id, 1, ['statusAt' => $at, 'lat' => $place['lat'], 'lng' => $place['lng'], 'accuracyM' => 10, 'positionAt' => $at]);

    return [$network, $momen, $amira, $anas];
}

/** @param  array{template: string, params: array<string, string>}  $message */
function rendered(array $message, string $locale = 'en'): string
{
    return \Modules\Safety\Models\SafetyMessage::render($message['template'], $locale, $message['params']);
}

it('writes one arrival line per member, arrived or on the way', function () {
    [$network, , $amira, $anas] = arrivalTrip($this);

    $message = app(\Modules\Safety\Services\UpdateComposer::class)->arrival(NetworkState::load($network, now()->toImmutable()), [$amira->id, $anas->id], 'en');

    expect($message['template'])->toBe('arrived')
        ->and(rendered($message))->toContain('Amira arrived at 20:20')
        ->toContain('Anas: on the way')
        ->toContain('Ain Draham camping trip')
        ->toContain('*update*');
});

it('never puts a newline in a parameter', function () {
    [$network, , $amira, $anas] = arrivalTrip($this);
    $state = NetworkState::load($network, now()->toImmutable());
    $composer = app(\Modules\Safety\Services\UpdateComposer::class);

    foreach (['en', 'fr', 'ar'] as $locale) {
        foreach ([
            $composer->arrival($state, [$amira->id, $anas->id], $locale),
            $composer->evening($state, [$amira->id, $anas->id], $locale),
            $composer->groupArrival($state, $locale),
            $composer->groupEvening($state, $locale),
        ] as $message) {
            expect(collect($message['params'])->every(fn ($p) => ! str_contains($p, "\n")))->toBeTrue();
        }
    }
});

it('writes the evening with each member’s facts on one message', function () {
    [$network, , $amira, $anas] = arrivalTrip($this);

    $text = rendered(app(\Modules\Safety\Services\UpdateComposer::class)->evening(NetworkState::load($network, now()->toImmutable()), [$amira->id, $anas->id], 'en'));

    expect($text)->toContain('Amira')->toContain('at the camp spot')
        ->toContain("Not heard from Anas's phone yet.")
        ->toContain('Trip ends');
});

it('lists nobody the message is about as a number to call', function () {
    [$network, , $amira, $anas] = arrivalTrip($this);
    SafetySetting::of($amira->id)->fill(['families_can_call' => true])->save();
    SafetySetting::of($anas->id)->fill(['families_can_call' => true])->save();
    carried($network, $anas->id, 2, ['hasData' => true]);
    carried($network, $amira->id, 1, ['hasData' => true]);
    $state = NetworkState::load($network, now()->toImmutable());
    $composer = app(\Modules\Safety\Services\UpdateComposer::class);

    expect(rendered($composer->evening($state, [$amira->id, $anas->id], 'en')))->not->toContain($amira->phone)->not->toContain($anas->phone)
        ->and(rendered($composer->evening($state, [$amira->id], 'en')))->toContain($anas->phone);
});

it('tells the trip contact how many have arrived', function () {
    [$network, , $amira] = arrivalTrip($this);

    $text = rendered(app(\Modules\Safety\Services\UpdateComposer::class)->groupArrival(NetworkState::load($network, now()->toImmutable()), 'en'));

    expect($text)->toContain('Ain Draham camping trip')->toContain('1 of 2 arrived');
});

it('has every new text in Darija, French and English', function () {
    foreach (['arrived', 'evening', 'group_arrived', 'group_evening', 'arrived_line', 'on_the_way_line', 'arrived_count'] as $key) {
        foreach (['ar', 'fr', 'en'] as $locale) {
            expect(__("safety::safety.{$key}", [], $locale))->not->toBe("safety::safety.{$key}");
        }
        expect(config("safety.templates.{$key}", 'none'))->toBeString();
    }
    foreach (['arrived', 'evening', 'group_arrived', 'group_evening'] as $template) {
        expect(config("safety.templates.{$template}"))->toBe("nemchiw_{$template}");
    }
    foreach (['ar', 'fr', 'en'] as $locale) {
        expect(__('safety::safety.contact_confirm', [], $locale))->not->toContain('23:00')
            ->and(__('safety::safety.trip_contact_confirm', [], $locale))->not->toContain('23:00');
    }
});
