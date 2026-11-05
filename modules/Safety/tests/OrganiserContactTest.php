<?php

use Modules\Identity\Models\User;
use Modules\Safety\Models\SafetyMessage;
use Modules\Trips\Tests\Factories\TripRequestFactory;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('asks the organiser\'s emergency contact to opt in when the network forms', function () {
    $request = TripRequestFactory::new()->accepted()->create();
    $organiser = User::find($request->trip->organiser_id);
    $organiser->update(['emergency_contact' => ['name' => 'Sami', 'phone' => '+21697000000']]);

    scan($this, $request, codeFor($request))->assertOk();

    expect(SafetyMessage::query()->where(['phone' => '+21697000000', 'template' => 'contact_confirm'])->count())->toBe(1);
});
