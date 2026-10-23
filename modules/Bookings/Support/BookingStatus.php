<?php

namespace Modules\Bookings\Support;

/** The same words as trip requests, so the app's request screens and history carry over. */
final class BookingStatus
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const JOINED = 'joined';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const CANCELLED = 'cancelled';

    public const CLOSED = 'closed';

    public const LAPSED = 'lapsed';

    /** Still running: holds places once accepted. */
    public const OPEN = [self::PENDING, self::ACCEPTED, self::JOINED];

    /** What holds places for the nights it covers. */
    public const HOLDING = [self::ACCEPTED, self::JOINED];
}
