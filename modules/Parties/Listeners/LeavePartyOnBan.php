<?php

namespace Modules\Parties\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Parties\Actions\LeaveParty;
use Modules\Parties\Actions\Parties;
use Modules\Shared\Events\UserBanned;

/** A banned person leaves their party; the lead passes on as when anyone leaves. */
final class LeavePartyOnBan
{
    public function __construct(private readonly LeaveParty $leave) {}

    public function handle(UserBanned $event): void
    {
        DB::transaction(function () use ($event) {
            Parties::lockPerson($event->userId);
            $party = Parties::openFor($event->userId);
            if ($party !== null) {
                ($this->leave)($party, $event->userId);
            }
        });
    }
}
