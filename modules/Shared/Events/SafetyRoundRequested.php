<?php

namespace Modules\Shared\Events;

/** A contact asked for an update: these people's phones (they had data lately) should run a Bluetooth round and upload. */
final class SafetyRoundRequested
{
    /** @param  list<string>  $userIds */
    public function __construct(public readonly string $networkId, public readonly array $userIds) {}
}
