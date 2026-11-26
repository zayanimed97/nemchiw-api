<?php

namespace Modules\Safety\Channels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyMessage;
use Modules\Safety\Models\SafetyRecipient;
use RuntimeException;

/**
 * Meta's Cloud API. Messages go as approved templates; a reply inside the 24-hour window the
 * contact opened by writing goes as plain text (free, and no template needed). A failure is
 * logged, never thrown: a lost update must not break the scheduled run or the webhook.
 */
final class WhatsAppSafetyMessenger implements SafetyMessenger
{
    private const SESSION_TEMPLATES = ['reply', 'fresh_update', 'arrived', 'evening', 'group_arrived', 'group_evening'];

    /** @param  array{token: string, phone_number_id: string, graph_version: string, languages: array<string, string>}  $whatsapp */
    public function __construct(private readonly array $whatsapp, private readonly array $templates)
    {
        foreach (['token', 'phone_number_id', 'graph_version'] as $key) {
            if (($whatsapp[$key] ?? '') === '') {
                throw new RuntimeException("Safety WhatsApp channel needs otp.whatsapp.{$key}");
            }
        }
    }

    public function send(string $phone, string $template, string $locale, array $params, ?string $networkId = null, ?string $memberUserId = null): void
    {
        $body = SafetyMessage::render($template, $locale, $params);
        SafetyMessage::record($phone, 'out', $body, $template, $locale, $networkId, $memberUserId);

        $lastInbound = SafetyRecipient::query()->find($phone)?->last_inbound_at;
        $session = in_array($template, self::SESSION_TEMPLATES, true) && $lastInbound !== null && $lastInbound->gt(now()->subHours(24));
        $payload = $session
            ? ['type' => 'text', 'text' => ['body' => $body]]
            : ['type' => 'template', 'template' => [
                'name' => $this->templates[$template] ?? $template,
                'language' => ['code' => $this->whatsapp['languages'][$locale] ?? $locale],
                'components' => [['type' => 'body', 'parameters' => array_map(
                    fn ($value) => ['type' => 'text', 'text' => (string) $value],
                    array_values($params),
                )]],
            ]];

        try {
            $response = Http::withToken($this->whatsapp['token'])->acceptJson()->timeout(5)->connectTimeout(3)
                ->post(sprintf('https://graph.facebook.com/%s/%s/messages', rawurlencode($this->whatsapp['graph_version']), rawurlencode($this->whatsapp['phone_number_id'])), [
                    'messaging_product' => 'whatsapp',
                    'to' => ltrim($phone, '+'),
                    ...$payload,
                ]);
            if ($response->failed()) {
                Log::warning('Safety WhatsApp: send refused', ['template' => $template, 'status' => $response->status(), 'meta_code' => $response->json('error.code')]);
            }
        } catch (ConnectionException) {
            Log::warning('Safety WhatsApp: Meta unreachable', ['template' => $template]);
        }
    }
}
