<?php

use Modules\Identity\Contracts\Accounts;

it("moves a banned leader's party to the next member", function () {
    $leader = tripReady();
    $party = makeParty($this, $leader);
    $member = tripReady();
    joinParty($this, $party, $member);

    app(Accounts::class)->ban($leader->id, 'Harassment', 'admin-1');

    expect($party->fresh()->leader_id)->toBe($member->id);
});
