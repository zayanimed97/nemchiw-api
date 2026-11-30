<?php

namespace Modules\Shared\Events;

/** A hike starts within the hour or so: these phones refresh their safety list, which starts their path. */
final class HikeWindowOpening
{
    /** @param  list<string>  $userIds  the organiser and every scanned member */
    public function __construct(public readonly string $tripId, public readonly array $userIds) {}
}
