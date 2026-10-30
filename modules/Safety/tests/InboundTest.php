<?php

use Modules\Safety\Actions\HandleInbound;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;

beforeEach(function () {
    $this->travelTo('2026-10-10 10:00:00');
    $amira = tripReady(['first_name' => 'Amira', 'emergency_contact' => null]);
    $this->withToken(tokenFor($amira))->patchJson('/api/v1/me', ['emergencyContact' => ['name' => 'Mama', 'phone' => '+21698000000']])->assertOk();
});

function lastReply(): SafetyMessage
{
    return SafetyMessage::query()->where('direction', 'out')->latest('id')->firstOrFail();
}

it('confirms on yes and says what comes next', function () {
    app(HandleInbound::class)('+21698000000', 'yes');

    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('confirmed')
        ->and(lastReply()->body)->toContain('Amira')
        ->and(SafetyMessage::query()->where('direction', 'in')->sole()->body)->toBe('yes');
});

it('declines on no', function () {
    app(HandleInbound::class)('+21698000000', 'لا');

    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('declined');
});

it('pauses until 07:00 Tunis and stops on stop', function () {
    $this->travelTo('2026-10-10 21:30:00'); // 22:30 Tunis
    app(HandleInbound::class)('+21698000000', 'Pause');
    expect(SafetyRecipient::query()->find('+21698000000')->paused_until->toIso8601String())->toBe('2026-10-11T06:00:00+00:00');

    app(HandleInbound::class)('+21698000000', 'بطّل');
    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('stopped');
});

it('switches the contact to the language they ask for', function () {
    app(HandleInbound::class)('+21698000000', 'English');

    expect(SafetyRecipient::query()->find('+21698000000')->locale)->toBe('en')
        ->and(lastReply()->locale)->toBe('en');
});

it('answers anything else with the help line', function () {
    app(HandleInbound::class)('+21698000000', 'who is this?');

    expect(lastReply()->template)->toBe('reply')
        ->and(SafetyRecipient::query()->find('+21698000000')->state)->toBe('pending');
});

it('refuses a webhook with a bad signature', function () {
    config(['safety.whatsapp.app_secret' => 'secret']);

    $this->postJson('/api/v1/webhooks/whatsapp', ['entry' => []], ['X-Hub-Signature-256' => 'sha256=nope'])->assertStatus(401);
});

it('handles a signed button tap from Meta', function () {
    config(['safety.whatsapp.app_secret' => 'secret']);
    $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [
        ['from' => '21698000000', 'type' => 'button', 'button' => ['payload' => 'yes', 'text' => 'Yes']],
    ]]]]]]]);

    $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret'),
    ], $body)->assertOk();

    expect(SafetyRecipient::query()->find('+21698000000')->state)->toBe('confirmed');
});

it('answers Meta’s verification handshake', function () {
    config(['safety.whatsapp.verify_token' => 'v-token']);

    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=v-token&hub.challenge=42')->assertOk()->assertSee('42');
    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=42')->assertForbidden();
});
