<?php

namespace Modules\Chat\Listeners;

use Modules\Chat\Models\Conversation;
use Modules\Chat\Services\Conversations;
use Modules\Shared\Events\HikeMoved;

/** A hike's times changed: a line in every open conversation of the trip, like a moved meetup. */
final class NoteHikeMoved
{
    public function __construct(private readonly Conversations $conversations) {}

    public function handle(HikeMoved $event): void
    {
        Conversation::query()
            ->where('trip_id', $event->tripId)
            ->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()->format('Y-m-d H:i:s.v')))
            ->each(fn (Conversation $c) => $this->conversations->system($c, 'hike_moved', ['day' => $event->day, 'startsAt' => $event->startsAt], $event->organiserId));
    }
}
