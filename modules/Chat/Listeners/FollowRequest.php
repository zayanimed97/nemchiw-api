<?php

namespace Modules\Chat\Listeners;

use Modules\Chat\Models\Conversation;
use Modules\Chat\Services\Conversations;
use Modules\Identity\Contracts\People;
use Modules\Shared\Events\RequestChanged;
use Modules\Trips\Contracts\TripRequests;

/** Every later change becomes a system line; an ending closes the conversation. */
final class FollowRequest
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly People $people,
        private readonly TripRequests $requests,
    ) {}

    public function handle(RequestChanged $event): void
    {
        if ($event->change === 'asked') {
            return;
        }
        $conversation = Conversation::query()->where('request_id', $event->requestId)->first();
        if ($conversation === null) {
            return; // a request from before 3.3
        }
        if (in_array($event->change, ['member_left', 'member_removed', 'leader_changed'], true)) {
            $this->partyLine($conversation, $event);

            return;
        }
        $actorId = match ($event->by) {
            'camper' => $event->leaderId,
            'organiser' => $event->organiserId,
            default => null,
        };
        $params = [];
        if ($actorId !== null) {
            $params['name'] = (string) ($this->people->publicProfiles([$actorId])[$actorId]['firstName'] ?? '');
        }
        if (str_starts_with($event->change, 'transport_')) {
            $params['seats'] = (int) $event->note; // how many of the request's people ride the vehicle
        }
        if ($event->change === 'trip_cancelled') {
            // Campers who already paid sort it out with the organiser here: open a week more.
            $trip = $this->requests->trip($event->tripId);
            if (($trip['cancelReason'] ?? null) !== null) {
                $params['name'] = (string) ($this->people->publicProfiles([$event->organiserId])[$event->organiserId]['firstName'] ?? '');
                $params['reason'] = (string) $trip['cancelReason'];
            }
            $conversation->forceFill(['closes_at' => now()->addDays((int) config('chat.cancelled_open_days'))])->save();
        } elseif (in_array($event->change, RequestChanged::ENDINGS, true)) {
            $conversation->forceFill(['closes_at' => now()])->save();
        }
        $this->conversations->system($conversation, $event->change, $params, $actorId);
    }

    /** Party changes name the people involved (`note`), not `by`. Runs before FollowParty moves camper_id. */
    private function partyLine(Conversation $conversation, RequestChanged $event): void
    {
        if ($event->change === 'leader_changed') {
            $ids = array_values(array_filter([$conversation->camper_id, $event->leaderId]));
            $names = $this->people->publicProfiles($ids);
            $name = fn (?string $id) => (string) ($names[$id ?? '']['firstName'] ?? '');
            $this->conversations->system($conversation, 'party_leader_changed', ['from' => $name($conversation->camper_id), 'to' => $name($event->leaderId)], null);

            return;
        }
        $personId = (string) $event->note;
        $name = (string) ($this->people->publicProfiles([$personId])[$personId]['firstName'] ?? '');
        $this->conversations->system(
            $conversation,
            $event->change === 'member_left' ? 'party_member_left' : 'party_member_removed',
            ['name' => $name],
            // A deleted account is gone by now: no actor to point at.
            $event->change === 'member_left' ? ($name === '' ? null : $personId) : $event->leaderId,
        );
    }
}
