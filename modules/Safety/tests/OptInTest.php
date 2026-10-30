<?php

use Illuminate\Support\Facades\Http;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('asks a new contact once, in Darija by default', function () {
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);

    $this->withToken(tokenFor($amira))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();

    $message = SafetyMessage::query()->sole();
    expect($message->phone)->toBe('+21698000000')
        ->and($message->template)->toBe('contact_confirm')
        ->and($message->locale)->toBe('ar')
        ->and($message->direction)->toBe('out')
        ->and($message->body)->toContain('Amira');
});

it('asks in the language the camper picked for the contact', function () {
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);
    $token = tokenFor($amira);
    $this->withToken($token)->patchJson('/api/v1/safety/settings', ['contactLocale' => 'fr'])->assertOk();

    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Maman', 'phone' => '+21698000000']])->assertOk();

    expect(SafetyMessage::query()->sole()->locale)->toBe('fr');
});

it('sends the Meta template through the WhatsApp channel', function () {
    config(['safety.channel' => 'whatsapp', 'otp.whatsapp.token' => 't', 'otp.whatsapp.phone_number_id' => '123']);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]])]);
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);

    $this->withToken(tokenFor($amira))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();

    Http::assertSent(fn ($r) => $r['to'] === '21698000000'
        && $r['template']['name'] === 'nemchiw_contact_confirm'
        && $r['template']['language']['code'] === 'ar'
        && $r['template']['components'][0]['parameters'][0]['text'] === 'Amira');
    expect(SafetyMessage::query()->count())->toBe(1);
});

it('asks again after a stop when the camper sets the contact again', function () {
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);
    $token = tokenFor($amira);
    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();
    SafetyRecipient::query()->whereKey('+21698000000')->update(['state' => 'stopped']);

    $this->withToken($token)->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();

    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('pending')
        ->and(SafetyMessage::query()->where('template', 'contact_confirm')->count())->toBe(2);
});
