<?php

namespace Modules\Shared\Events;

/**
 * Someone joined a network: the phones of the people already in fetch the list again (a silent
 * push), so they can name the newcomer they hear by Bluetooth at camp with no signal.
 */
final class SafetyRosterChanged
{
    /** @param  list<string>  $userIds */
    public function __construct(public readonly string $networkId, public readonly array $userIds) {}
}
