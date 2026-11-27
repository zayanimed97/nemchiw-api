<?php

namespace Modules\Trips\Support;

/** How the group gets there (complaints round 4): everyone on site, all in the organiser's vehicle, or both. */
final class Transport
{
    public const ON_SITE = 'on_site';

    public const TOGETHER = 'together';

    public const BOTH = 'both';

    public const ALL = [self::ON_SITE, self::TOGETHER, self::BOTH];

    public const VEHICLE_TYPES = ['bus', 'minibus', 'louage', 'van', '4x4', 'car'];

    /** Seats for campers in one vehicle, not counting the organiser or the driver. */
    public const MAX_SEATS = 60;
}
