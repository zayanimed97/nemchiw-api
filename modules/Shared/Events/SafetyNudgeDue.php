<?php

namespace Modules\Shared\Events;

/** A phone in a running network stopped sharing (likely swiped away): ask its owner to open Nemchiw. Never sent to anyone else. */
final class SafetyNudgeDue
{
    public function __construct(public readonly string $userId, public readonly string $networkId) {}
}
