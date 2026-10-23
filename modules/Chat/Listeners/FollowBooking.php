<?php

namespace Modules\Chat\Listeners;

use Carbon\CarbonImmutable;
use Modules\Bookings\Contracts\Stays;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Services\Conversations;
use Modules\Identity\Contracts\People;
use Modules\Shared\Events\BookingChanged;

/**
 * Every later change to a booking becomes a system line. An ending closes the conversation; a
 * scan keeps it open until 7 days after check-out; a new manager takes the centre's side.
 */
final class FollowBooking
{
    public function __construct(private readonly Conversations $conversations, private readonly People $people, private readonly Stays $stays) {}

    public function handle(BookingChanged $event): void
    {
        if ($event->change === 'asked') {
            return;
        }
        $conversation = Conversation::query()->where('booking_id', $event->bookingId)->first();
        if ($conversation === null) {
            return;
        }
        if ($event->change === 'manager_changed') {
            $conversation->forceFill(['organiser_id' => $event->note])->save();
            $this->conversations->system($conversation, 'stay_manager_changed', [], null);

            return;
        }
        $actorId = match ($event->by) {
            'camper' => $event->leaderId,
            'centre' => $event->managerId,
            default => null,
        };
        $params = $actorId === null ? [] : ['name' => (string) ($this->people->publicProfiles([$actorId])[$actorId]['firstName'] ?? '')];
        if (in_array($event->change, BookingChanged::ENDINGS, true)) {
            $conversation->forceFill(['closes_at' => now()])->save();
        }
        if ($event->change === 'scanned') {
            $checkOut = $this->stays->conversationContext($event->bookingId)['checkOut'] ?? null;
            if ($checkOut !== null) {
                $conversation->forceFill(['closes_at' => CarbonImmutable::parse($checkOut, 'Africa/Tunis')->addDays(7)])->save();
            }
        }
        $key = $event->change === 'accepted' && $event->note === 'changes' ? 'stay_accepted_changes' : $event->change;
        $this->conversations->system($conversation, $key, $params, $actorId);
    }
}
