<?php

namespace Modules\Safety\Listeners;

use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Shared\Events\EmergencyContactChanged;

final class LinkOnContactChange
{
    public function __construct(private readonly LinkEmergencyContact $link) {}

    public function handle(EmergencyContactChanged $event): void
    {
        ($this->link)($event->userId);
    }
}
