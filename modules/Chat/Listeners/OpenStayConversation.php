<?php

namespace Modules\Chat\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Bookings\Contracts\Stays;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Services\Conversations;
use Modules\Identity\Contracts\People;
use Modules\Shared\Events\BookingChanged;

/** Asking a centre opens the booking's conversation: the "asked" line, then the camper's note. */
final class OpenStayConversation
{
    public function __construct(private readonly Stays $stays, private readonly Conversations $conversations, private readonly People $people) {}

    public function handle(BookingChanged $event): void
    {
        if ($event->change !== 'asked' || Conversation::query()->where('booking_id', $event->bookingId)->exists()) {
            return;
        }
        $context = $this->stays->conversationContext($event->bookingId);
        if ($context === null) {
            return;
        }
        $conversation = Conversation::query()->create([
            'booking_id' => $event->bookingId,
            'camper_id' => $event->leaderId,
            'organiser_id' => $event->managerId,
            'trip_title' => Str::limit($context['centreName'], 117),
            'trip_kind' => 'stay',
            'trip_starts_at' => CarbonImmutable::parse($context['startsAt']),
        ]);
        $readers = array_values(array_diff($context['memberIds'], [$event->leaderId, (string) $event->managerId]));
        if ($readers !== []) {
            DB::table('conversation_readers')->insert(array_map(fn (string $id) => ['conversation_id' => $conversation->id, 'user_id' => $id], $readers));
        }
        $name = $this->people->publicProfiles([$event->leaderId])[$event->leaderId]['firstName'] ?? '';
        $this->conversations->system($conversation, 'asked', ['name' => (string) $name], $event->leaderId);
        if ($event->note !== null && trim($event->note) !== '') {
            $this->conversations->post($conversation, $event->leaderId, [
                'clientId' => (string) Str::uuid(), 'kind' => 'text', 'body' => trim($event->note),
            ], announce: false);
        }
    }
}
