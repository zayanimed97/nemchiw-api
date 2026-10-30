<?php

namespace Modules\Safety\Actions;

use Modules\Safety\Contracts\SafetyMessenger;
use Throwable;

/** The one message a contact gets before saying yes: who added them and what they would receive. */
final class OptIn
{
    public function __invoke(string $phone, string $camperFirstName, string $locale): void
    {
        $this->send($phone, 'contact_confirm', $locale, ['name' => $camperFirstName]);
    }

    /** The trip contact (someone at base) is asked the same way, about the whole group. */
    public function tripContact(string $phone, string $organiserFirstName, string $tripTitle, string $locale): void
    {
        $this->send($phone, 'trip_contact_confirm', $locale, ['organiser' => $organiserFirstName, 'trip' => $tripTitle]);
    }

    /** Already confirmed for someone else: no question, but they should know who else this is about. */
    public function added(string $phone, string $camperFirstName, string $locale): void
    {
        $this->send($phone, 'contact_added', $locale, ['name' => $camperFirstName]);
    }

    /**
     * The messenger is resolved here, not injected: without a WhatsApp account it can't be built,
     * and that must not stop a network forming or a contact being saved.
     *
     * @param  array<string, string>  $params
     */
    private function send(string $phone, string $template, string $locale, array $params): void
    {
        try {
            app(SafetyMessenger::class)->send($phone, $template, $locale, $params);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
