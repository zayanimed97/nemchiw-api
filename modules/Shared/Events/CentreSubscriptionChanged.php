<?php

namespace Modules\Shared\Events;

/** A centre's subscription moved or ended: its `bookable` changes, so the feed must resend it. */
final class CentreSubscriptionChanged
{
    public function __construct(public readonly string $centreId) {}
}
