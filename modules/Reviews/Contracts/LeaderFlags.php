<?php

namespace Modules\Reviews\Contracts;

/** Trips where at least two different campers said the organiser wasn't the one leading. */
interface LeaderFlags
{
    public const NO_ANSWERS = 2;

    /** @return list<string> */
    public function flaggedOrganiserIds(): array;

    /** @return list<string> trip ids */
    public function tripsFlagged(string $organiserId): array;
}
