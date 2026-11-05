<?php

namespace Modules\Shared\Events;

/**
 * A new alarm event reached the server (first copy only). The people in `recipientIds` (the
 * network's members except its author) get it by push: their phones apply it and, for danger,
 * ring. Names are the event's target and author, for the banner.
 */
final class SafetyEventStored
{
    /** @param  list<string>  $recipientIds */
    public function __construct(
        public readonly string $networkId,
        public readonly int $kind,
        public readonly string $event,
        public readonly array $recipientIds,
        public readonly ?string $targetName,
        public readonly ?string $authorName,
        // The target's gender, for the Arabic banner (يحتاج / تحتاج).
        public readonly ?string $targetGender = null,
    ) {}
}
