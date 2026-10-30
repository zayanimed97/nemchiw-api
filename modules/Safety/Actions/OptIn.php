<?php

namespace Modules\Safety\Actions;

use Modules\Safety\Contracts\SafetyMessenger;

/** The one message a contact gets before saying yes: who added them and what they would receive. */
final class OptIn
{
    public function __construct(private readonly SafetyMessenger $messenger) {}

    public function __invoke(string $phone, string $camperFirstName, string $locale): void
    {
        $this->messenger->send($phone, 'contact_confirm', $locale, ['name' => $camperFirstName]);
    }

    /** The trip contact (someone at base) is asked the same way, about the whole group. */
    public function tripContact(string $phone, string $organiserFirstName, string $tripTitle, string $locale): void
    {
        $this->messenger->send($phone, 'trip_contact_confirm', $locale, ['organiser' => $organiserFirstName, 'trip' => $tripTitle]);
    }
}
