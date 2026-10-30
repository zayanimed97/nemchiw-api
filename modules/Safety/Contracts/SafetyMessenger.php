<?php

namespace Modules\Safety\Contracts;

/** Writes to a contact on WhatsApp (or the log in development). Every message is kept in safety_messages. */
interface SafetyMessenger
{
    /**
     * @param  string  $template  contact_confirm, update, group_update, fresh_update, reply, ended, sharing_off
     * @param  string  $locale  ar, fr, en
     * @param  array<string, string>  $params  in the order the Meta template numbers them
     */
    public function send(string $phone, string $template, string $locale, array $params, ?string $networkId = null, ?string $memberUserId = null): void;
}
