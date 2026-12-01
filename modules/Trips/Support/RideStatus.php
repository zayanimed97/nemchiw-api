<?php

namespace Modules\Trips\Support;

/** A seat ask in someone's car. Only accepted rides hold seats. */
final class RideStatus
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    public const LEFT = 'left';

    public const REMOVED = 'removed';

    public const ENDED = 'ended';

    /** Still asking or riding. */
    public const LIVE = [self::PENDING, self::ACCEPTED];
}
