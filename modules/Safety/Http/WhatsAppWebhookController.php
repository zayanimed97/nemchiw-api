<?php

namespace Modules\Safety\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Safety\Actions\HandleInbound;

/** Meta's webhook: the subscription handshake, then contacts' messages and button taps. */
final class WhatsAppWebhookController
{
    public function verify(Request $request): Response
    {
        $token = (string) config('safety.whatsapp.verify_token');
        if ($token === '' || $request->query('hub_mode') !== 'subscribe' || ! hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response('', 403);
        }

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request, HandleInbound $handle): Response
    {
        $secret = (string) config('safety.whatsapp.app_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            return response('', 401);
        }
        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['messages'] ?? []) as $message) {
                    $text = $message['button']['payload'] ?? $message['interactive']['button_reply']['id'] ?? $message['text']['body'] ?? null;
                    if (is_string($text) && isset($message['from'])) {
                        $handle('+'.ltrim((string) $message['from'], '+'), $text);
                    }
                }
            }
        }

        return response('', 200);
    }
}
