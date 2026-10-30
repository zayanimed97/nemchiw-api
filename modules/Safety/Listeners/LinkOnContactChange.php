<?php

namespace Modules\Safety\Listeners;

use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Shared\Events\EmergencyContactChanged;
use Throwable;

final class LinkOnContactChange
{
    public function __construct(private readonly LinkEmergencyContact $link) {}

    public function handle(EmergencyContactChanged $event): void
    {
        // A contact that can't be asked right now must not fail the profile save.
        try {
            ($this->link)($event->userId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
