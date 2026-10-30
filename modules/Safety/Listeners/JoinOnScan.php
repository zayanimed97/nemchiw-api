<?php

namespace Modules\Safety\Listeners;

use Illuminate\Contracts\Container\Container;
use Modules\Identity\Events\AccountDeleting;
use Modules\Safety\Actions\JoinNetwork;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Events\TripContactChanged;
use Modules\Shared\Events\UserBanned;
use Throwable;

/**
 * Keeps networks in step with trips and stays. Resolved lazily and never throws: nothing about
 * safety may fail a scan, an accept or a cancellation.
 */
final class JoinOnScan
{
    /** The key reaches the organiser's phone at the accept: at camp there may be no signal to fetch it. */
    private const JOIN = ['accepted', 'scanned'];

    private const SYNC = ['member_left', 'member_removed'];

    public function __construct(private readonly Container $container) {}

    public function handle(RequestChanged|BookingChanged $event): void
    {
        $this->safely(function () use ($event) {
            $join = $this->container->make(JoinNetwork::class);
            [$kind, $subject] = $event instanceof RequestChanged ? ['trip', $event->tripId] : ['stay', $event->bookingId];
            $endings = $event instanceof RequestChanged ? RequestChanged::ENDINGS : BookingChanged::ENDINGS;
            if (in_array($event->change, self::JOIN, true)) {
                $join($kind, $subject);
            } elseif (in_array($event->change, self::SYNC, true) || in_array($event->change, $endings, true)) {
                $join->sync($kind, $subject);
            }
        });
    }

    public function tripContact(TripContactChanged $event): void
    {
        $this->safely(fn () => $this->container->make(JoinNetwork::class)->sync('trip', $event->tripId));
    }

    public function leave(UserBanned|AccountDeleting $event): void
    {
        SafetyMember::query()->where('user_id', $event->userId)->delete();
        SafetyLink::query()->where('user_id', $event->userId)->delete();
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
