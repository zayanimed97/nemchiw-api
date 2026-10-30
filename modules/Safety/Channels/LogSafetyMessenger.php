<?php

namespace Modules\Safety\Channels;

use Illuminate\Support\Facades\Log;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyMessage;

/** Development: the message is written to the log and kept, nothing leaves the machine. */
final class LogSafetyMessenger implements SafetyMessenger
{
    public function send(string $phone, string $template, string $locale, array $params, ?string $networkId = null, ?string $memberUserId = null): void
    {
        $body = SafetyMessage::render($template, $locale, $params);
        SafetyMessage::record($phone, 'out', $body, $template, $locale, $networkId, $memberUserId);
        Log::info("Safety WhatsApp to {$phone} ({$template}, {$locale}):\n{$body}");
    }
}
