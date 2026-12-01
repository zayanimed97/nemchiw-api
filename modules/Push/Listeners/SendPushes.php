<?php

namespace Modules\Push\Listeners;

use Carbon\CarbonImmutable;
use Modules\Bookings\Contracts\Stays;
use Modules\Chat\Contracts\ConversationDirectory;
use Modules\Chat\Events\MessagePosted;
use Modules\Identity\Contracts\People;
use Modules\Push\Services\Notice;
use Modules\Push\Services\PushSender;
use Modules\Shared\Events\ApplicationDecided;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\CarChanged;
use Modules\Shared\Events\CreditsExpiring;
use Modules\Shared\Events\FriendRequestChanged;
use Modules\Shared\Events\NoticeIssued;
use Modules\Shared\Events\OutingStarted;
use Modules\Shared\Events\PartyChanged;
use Modules\Shared\Events\PaymentDecided;
use Modules\Shared\Events\ReportResolved;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Events\ReviewDecided;
use Modules\Shared\Events\ReviewInviteDue;
use Modules\Shared\Events\SafetyEventStored;
use Modules\Shared\Events\SafetyNudgeDue;
use Modules\Shared\Events\SafetyRosterChanged;
use Modules\Shared\Events\HikeWindowOpening;
use Modules\Shared\Events\SafetyRoundRequested;
use Modules\Shared\Events\StayReminderDue;
use Modules\Shared\Events\StayReviewInviteDue;
use Modules\Shared\Events\SubscriptionEnding;
use Modules\Shared\Events\TripReminderDue;
use Modules\Shared\Places\PlaceModerated;
use Modules\Trips\Contracts\TripRequests;

/** Who hears about what. Texts live in lang/{ar,fr,en}/push.php. */
final class SendPushes
{
    public function __construct(
        private readonly PushSender $sender,
        private readonly ConversationDirectory $conversations,
        private readonly TripRequests $requests,
        private readonly People $people,
    ) {}

    public function message(MessagePosted $event): void
    {
        $notices = [];
        foreach ($event->recipientIds as $recipientId) {
            if ($this->conversations->isViewing($event->conversationId, $recipientId)) {
                continue;
            }
            $notices[] = new Notice(
                $recipientId,
                'message_title',
                ['name' => $event->senderName ?? '', 'trip' => $event->tripTitle],
                body: match ($event->kind) {
                    'photo' => 'photo',
                    'location' => 'location',
                    default => null,
                },
                rawBody: $event->kind === 'text' ? $event->body : null,
                data: ['type' => 'message', 'conversationId' => $event->conversationId],
                thread: $event->conversationId,
            );
        }
        $this->sender->send($notices);
    }

    public function requestChanged(RequestChanged $event): void
    {
        $trip = $this->requests->trip($event->tripId);
        if ($trip === null) {
            return;
        }
        $conversationId = $this->conversations->idForRequest($event->requestId);
        $data = $conversationId !== null
            ? ['type' => 'message', 'conversationId' => $conversationId]
            : ['type' => 'trip', 'tripId' => $event->tripId];
        $names = $this->people->publicProfiles([$event->leaderId, $event->organiserId]);
        $camper = (string) ($names[$event->leaderId]['firstName'] ?? '');
        $organiser = (string) ($names[$event->organiserId]['firstName'] ?? '');
        $params = ['trip' => $trip['title'], 'name' => $camper];
        $members = $this->requests->context([$event->requestId])[$event->requestId]['memberIds'] ?? [];
        $members = $members === [] ? [$event->leaderId] : $members;
        // Every request member hears the news (a party is several people), not only the leader.
        $toCamper = fn (string $title, ?string $body = null, array $extra = []) => array_map(
            fn (string $id) => new Notice($id, $title, array_merge($params, $extra), $body, data: $data, thread: $conversationId),
            $members,
        );
        $toOrganiser = fn (string $title, ?string $body = null) => new Notice($event->organiserId, $title, $params, $body, data: $data, thread: $conversationId);

        $notices = match ($event->change) {
            'asked' => [$toOrganiser('new_request', 'new_request_body')],
            'withdrawn' => [$toOrganiser('withdrawn')],
            'accepted' => $toCamper('accepted', $trip['kind'] === 'hike_community' ? 'accepted_body_free' : 'accepted_body', ['name' => $organiser]),
            'declined' => $toCamper('declined'),
            'cancelled' => $toCamper('cancelled'),
            'scanned' => [...$toCamper('joined_you'), $toOrganiser('joined')],
            'transport_changed' => $event->by === 'camper' ? [$toOrganiser('transport_changed', 'transport_changed_body')] : [],
            'transport_asked' => [$toOrganiser('transport_asked', 'transport_asked_body')],
            'transport_accepted' => $toCamper('transport_accepted', 'transport_accepted_body', ['name' => $organiser]),
            'transport_declined' => $toCamper('transport_declined', 'transport_declined_body', ['name' => $organiser]),
            // The organiser's own words as the text; a cancel by the system or the team says so plainly.
            'trip_cancelled' => ($trip['cancelReason'] ?? null) !== null
                ? array_map(fn (string $id) => new Notice($id, 'trip_cancelled', $params, rawBody: $trip['cancelReason'], data: $data, thread: $conversationId), $members)
                : $toCamper('trip_cancelled', 'trip_cancelled_system_body'),
            default => [], // lapsed, closed: the trip started, or the reporter hears through ReportResolved
        };
        $this->sender->send($notices);
    }

    /** Carpools: the driver hears asks and departures, riders hear the answer and the car going. */
    public function carChanged(CarChanged $event): void
    {
        $trip = $this->requests->trip($event->tripId);
        $car = $this->requests->car($event->carId);
        if ($trip === null || $car === null) {
            return;
        }
        $rider = $event->requestId === null ? null : ($this->requests->context([$event->requestId])[$event->requestId] ?? null);
        $names = $this->people->publicProfiles(array_values(array_filter([$event->driverId, $rider['leaderId'] ?? null])));
        $driverName = (string) ($names[$event->driverId]['firstName'] ?? '');
        $riderName = (string) ($names[$rider['leaderId'] ?? '']['firstName'] ?? '');
        $toTrip = ['type' => 'trip', 'tripId' => $event->tripId];
        $chatId = $this->conversations->idForCar($event->carId);
        $toChat = $chatId === null ? $toTrip : ['type' => 'message', 'conversationId' => $chatId];
        $everyone = fn (array $requestIds) => array_values(array_unique(array_merge(...array_map(
            fn (array $c) => $c['memberIds'], array_values($this->requests->context($requestIds)),
        ) ?: [[]])));
        $riders = fn (string $title, array $data) => array_map(
            fn (string $id) => new Notice($id, $title, ['name' => $driverName, 'trip' => $trip['title']], data: $data),
            $rider === null ? [] : $rider['memberIds'],
        );
        $seats = (int) ($event->rideId === null ? 0 : ($this->requests->ride($event->rideId)['seats'] ?? 0));

        $notices = match ($event->change) {
            'asked' => [new Notice($event->driverId, $seats === 1 ? 'ride_asked_one' : 'ride_asked', ['name' => $riderName, 'seats' => (string) $seats, 'trip' => $trip['title']], data: $toTrip)],
            'accepted' => $riders('ride_accepted', $toChat),
            'declined' => $riders('ride_declined', $toTrip),
            'rider_removed' => $riders('ride_removed', $toTrip),
            'left' => [new Notice($event->driverId, 'ride_left', ['name' => $riderName, 'trip' => $trip['title']], data: $toChat)],
            // Riders hear their car went, however it went, except when the whole trip was cancelled (they hear that).
            'removed' => $event->by !== 'trip' ? array_map(
                fn (string $id) => new Notice($id, 'ride_cancelled', ['name' => $driverName, 'trip' => $trip['title']], data: $toTrip),
                $everyone($car['endedByRemoval']),
            ) : [],
            default => [],
        };
        $this->sender->send($notices);
    }

    public function bookingChanged(BookingChanged $event): void
    {
        $stay = app(Stays::class)->conversationContext($event->bookingId);
        if ($stay === null) {
            return;
        }
        $conversationId = $this->conversations->idForBooking($event->bookingId);
        $data = $conversationId !== null
            ? ['type' => 'message', 'conversationId' => $conversationId]
            : ['type' => 'stay', 'bookingId' => $event->bookingId];
        $camper = (string) ($this->people->publicProfiles([$event->leaderId])[$event->leaderId]['firstName'] ?? '');
        $params = ['centre' => $stay['centreName'], 'name' => $camper, 'people' => (string) $stay['people'], 'nights' => (string) $stay['nights']];
        $toCampers = fn (string $title, ?string $body = null) => array_map(
            fn (string $id) => new Notice($id, $title, $params, $body, data: $data, thread: $conversationId),
            $stay['memberIds'],
        );
        $toCentre = fn (string $title, ?string $body = null) => $event->managerId === null ? [] : [new Notice($event->managerId, $title, $params, $body, data: $data, thread: $conversationId)];

        $notices = match ($event->change) {
            'asked' => $toCentre('stay_request', 'stay_request_body'),
            'withdrawn' => $toCentre('stay_withdrawn'),
            'accepted' => $toCampers('stay_accepted', 'stay_accepted_body'),
            'declined' => $toCampers('stay_declined'),
            'cancelled' => $toCampers('stay_cancelled'),
            'scanned' => $toCentre('stay_joined'),
            default => [], // lapsed, closed, manager_changed: no push
        };
        $this->sender->send($notices);
    }

    public function stayReminder(StayReminderDue $event): void
    {
        $stay = app(Stays::class)->conversationContext($event->bookingId);
        if ($stay === null) {
            return;
        }
        $data = ['type' => 'stay', 'bookingId' => $event->bookingId];
        $this->sender->send(array_map(
            fn (string $id) => new Notice($id, 'stay_reminder', ['centre' => $stay['centreName']], 'stay_reminder_body', data: $data),
            $stay['memberIds'],
        ));
    }

    public function stayReviewInvite(StayReviewInviteDue $event): void
    {
        $this->sender->send([new Notice($event->userId, 'review_invite', ['place' => $event->placeName], body: 'review_invite_body', data: ['type' => 'stay_review', 'bookingId' => $event->bookingId])]);
    }

    public function reminder(TripReminderDue $event): void
    {
        $trip = $this->requests->trip($event->tripId);
        if ($trip === null) {
            return;
        }
        $time = CarbonImmutable::parse($trip['meetupAt'])->setTimezone((string) config('push.timezone'))->format('H:i');
        $params = ['trip' => $trip['title'], 'time' => $time];
        $data = ['type' => 'trip', 'tripId' => $event->tripId];
        $notices = [new Notice($trip['organiserId'], 'reminder', $params, 'reminder_meetup', data: $data)];
        $open = $this->requests->requestsOfTrip($event->tripId, ['joined', 'accepted']);
        $contexts = $this->requests->context(array_column($open, 'requestId'));
        foreach ($open as $request) {
            $body = $request['status'] === 'joined' ? 'reminder_meetup' : 'reminder_pay';
            $members = $contexts[$request['requestId']]['memberIds'] ?? [];
            foreach ($members === [] ? [$request['leaderId']] : $members as $memberId) {
                $notices[] = new Notice($memberId, 'reminder', $params, $body, data: $data);
            }
        }
        $this->sender->send($notices);
    }

    public function application(ApplicationDecided $event): void
    {
        $body = $event->outcome === 'approved' ? ($event->trial ? 'application_approved_trial_body' : 'application_approved_body') : null;
        $this->sender->send([new Notice($event->userId, "application_{$event->outcome}", body: $body, data: ['type' => 'organiser'])]);
    }

    public function place(PlaceModerated $event): void
    {
        if ($event->createdBy === null) {
            return;
        }
        $title = $event->status === 'live' ? 'place_live' : 'place_rejected';
        $this->sender->send([new Notice($event->createdBy, $title, ['place' => $event->name], data: ['type' => 'place', 'kind' => $event->kind, 'id' => $event->id])]);
    }

    public function reviewInvite(ReviewInviteDue $event): void
    {
        $this->sender->send([new Notice($event->userId, 'review_invite', ['place' => $event->placeName], body: 'review_invite_body', data: ['type' => 'trip_review', 'tripId' => $event->tripId])]);
    }

    public function reviewDecided(ReviewDecided $event): void
    {
        $title = $event->status === 'approved' ? 'review_live' : 'review_rejected';
        $data = $event->bookingId !== null
            ? ['type' => 'review', 'bookingId' => $event->bookingId, 'status' => $event->status]
            : ['type' => 'review', 'tripId' => $event->tripId, 'status' => $event->status];
        $this->sender->send([new Notice($event->userId, $title, ['place' => $event->placeName], data: $data)]);
    }

    /** A receipt decided: credits added, or why not (opens Buy credits). */
    public function paymentDecided(PaymentDecided $event): void
    {
        if ($event->kind === 'subscription') {
            $notice = $event->status === 'accepted'
                ? new Notice($event->userId, 'subscription_renewed', ['date' => $this->day((string) $event->until)], body: 'subscription_renewed_body', data: ['type' => 'subscription', 'screen' => 'tab'])
                : new Notice($event->userId, 'payment_rejected', [], body: 'payment_rejected_body', data: ['type' => 'subscription', 'screen' => 'renew']);
            $this->sender->send([$notice]);

            return;
        }
        $notice = $event->status === 'accepted'
            ? new Notice($event->userId, 'credits_added', ['credits' => (string) $event->credits, 'balance' => (string) $event->balance], body: 'credits_added_body', data: ['type' => 'credits', 'screen' => 'tab'])
            : new Notice($event->userId, 'payment_rejected', [], body: 'payment_rejected_body', data: ['type' => 'credits', 'screen' => 'buy']);
        $this->sender->send([$notice]);
    }

    /** 7 days and 1 day before a centre's subscription ends. */
    public function subscriptionEnding(SubscriptionEnding $event): void
    {
        $this->sender->send([new Notice($event->managerId, 'subscription_ending', ['date' => $this->day($event->until)],
            body: 'subscription_ending_body', data: ['type' => 'subscription', 'screen' => 'renew'])]);
    }

    /** 14 days before bought credits run out. */
    public function creditsExpiring(CreditsExpiring $event): void
    {
        $this->sender->send([new Notice($event->organiserId, 'credits_expiring', [
            'credits' => (string) $event->credits,
            'date' => $this->day($event->expiresAt),
        ], body: 'credits_expiring_body', data: ['type' => 'credits', 'screen' => 'tab'])]);
    }

    /** "8 April" in each push language, on the Tunis calendar. @return array<string, string> */
    private function day(string $iso): array
    {
        $at = CarbonImmutable::parse($iso)->setTimezone('Africa/Tunis');
        $names = [];
        foreach (['ar', 'fr', 'en'] as $locale) {
            $list = (array) __('push::push.months', [], $locale);
            $names[$locale] = $at->day.' '.($list[$at->month - 1] ?? '');
        }

        return $names;
    }

    public function notice(NoticeIssued $event): void
    {
        $this->sender->send([new Notice($event->userId, 'notice', data: ['type' => 'notice', 'noticeId' => $event->noticeId])]);
    }

    public function report(ReportResolved $event): void
    {
        $trip = $this->requests->trip($event->tripId);
        $conversationId = $this->conversations->idForRequest($event->requestId);
        $data = $conversationId !== null ? ['type' => 'message', 'conversationId' => $conversationId] : ['type' => 'trip', 'tripId' => $event->tripId];
        $this->sender->send([new Notice($event->reporterId, 'report_reviewed', ['trip' => $trip['title'] ?? ''], data: $data)]);
    }

    /** Invitations and party news. Request-driven changes (`request_*`) are covered by `requestChanged`. */
    public function party(PartyChanged $event): void
    {
        $data = ['type' => 'party', 'partyId' => $event->partyId];
        $notice = fn (string $userId, string $title, array $params = []) => new Notice($userId, $title, $params, data: $data);
        $name = function (?string $id): string {
            return $id === null ? '' : (string) ($this->people->publicProfiles([$id])[$id]['firstName'] ?? '');
        };

        $notices = match ($event->change) {
            'invited' => $event->userId === null ? [] : [$notice($event->userId, 'party_invited', ['name' => $name($event->byId ?? $event->leaderId)])],
            'accepted' => [$notice($event->leaderId, 'party_accepted', ['name' => $name($event->userId)])],
            'declined' => [$notice($event->leaderId, 'party_declined', ['name' => $name($event->userId)])],
            'reminded' => $event->userId === null ? [] : [$notice($event->userId, 'party_reminder', ['name' => $name($event->byId ?? $event->leaderId)])],
            'reminded_ready' => $event->userId === null ? [] : [$notice($event->userId, 'party_ready_reminder', ['name' => $name($event->byId ?? $event->leaderId)])],
            'removed' => $event->userId === null ? [] : [$notice($event->userId, 'party_removed')],
            'leader_changed' => $this->leaderChanged($event, $name($event->userId ?? $event->leaderId), $notice),
            'ended', 'auto_ended' => $this->toRemaining($event, 'party_ended', [], $notice),
            default => [], // left, and the request_* changes
        };
        $this->sender->send($notices);
    }

    /** Friend requests: the receiver hears a request, the sender hears the answer. Declines are silent. */
    public function friend(FriendRequestChanged $event): void
    {
        $name = fn (string $id): string => (string) ($this->people->publicProfiles([$id])[$id]['firstName'] ?? '');

        $notices = match (true) {
            $event->change === 'requested' && $event->toId !== null => [new Notice($event->toId, 'friend_request', ['name' => $name($event->fromId)], data: ['type' => 'friend_request', 'requestId' => $event->requestId])],
            $event->change === 'accepted' && $event->toId !== null => [new Notice($event->fromId, 'friend_accepted', ['name' => $name($event->toId)], data: ['type' => 'friend', 'userId' => $event->toId])],
            default => [],
        };
        $this->sender->send($notices);
    }

    /**
     * The new leader hears that they lead now; everyone else remaining, who leads.
     *
     * @return list<Notice>
     */
    private function leaderChanged(PartyChanged $event, string $newLeaderName, callable $notice): array
    {
        $newLeaderId = $event->userId ?? $event->leaderId;

        return array_map(
            fn (Notice $n) => $n->userId === $newLeaderId ? $notice($n->userId, 'party_you_lead') : $n,
            $this->toRemaining($event, 'party_leader_changed', ['name' => $newLeaderName], $notice),
        );
    }

    /** @return list<Notice> */
    private function toRemaining(PartyChanged $event, string $title, array $params, callable $notice): array
    {
        $ids = array_values(array_diff($event->memberIds, $event->byId === null ? [] : [$event->byId]));

        return array_map(fn (string $id) => $notice($id, $title, $params), $ids);
    }

    /** A contact asked for news: these phones run a Bluetooth round and upload, without a banner. */
    public function safetyRound(SafetyRoundRequested $event): void
    {
        $this->sender->send(array_map(
            fn (string $userId) => new Notice($userId, 'safety_round', data: ['type' => 'safety_round', 'networkId' => $event->networkId], silent: true),
            $event->userIds,
        ));
    }

    /** A hike starts soon: these phones refresh their safety list (which starts the path), without a banner. */
    public function hikeWindow(HikeWindowOpening $event): void
    {
        $this->sender->send(array_map(
            fn (string $userId) => new Notice($userId, 'hike_window', data: ['type' => 'hike_window', 'tripId' => $event->tripId], silent: true),
            $event->userIds,
        ));
    }

    /** Someone joined: these phones fetch the network's list again, without a banner. */
    public function safetyRoster(SafetyRosterChanged $event): void
    {
        $this->sender->send(array_map(
            fn (string $userId) => new Notice($userId, 'safety_roster', data: ['type' => 'safety_roster', 'networkId' => $event->networkId], silent: true),
            $event->userIds,
        ));
    }

    /**
     * An alarm or lost event: every other member's phone applies it. Danger and lost ring; a solve and
     * a found are told; requests, takes, confirmations and paths travel silently.
     */
    public function safetyEvent(SafetyEventStored $event): void
    {
        $data = ['type' => 'safety_event', 'networkId' => $event->networkId, 'event' => $event->event, 'kind' => (string) $event->kind];
        $params = ['name' => (string) ($event->targetName ?? ''), 'raiser' => (string) ($event->authorName ?? '')];
        $this->sender->send(array_map(fn (string $userId) => match ($event->kind) {
            1 => new Notice($userId, $event->targetGender === 'female' ? 'danger_raised_female' : 'danger_raised', $params, body: 'danger_raised_body', data: $data, thread: "danger-{$event->networkId}", urgent: true),
            6 => new Notice($userId, 'danger_solved', $params, data: $data, thread: "danger-{$event->networkId}"),
            // Lost goes to the group only, like every safety push: never to anyone outside the trip.
            7 => new Notice($userId, $event->targetGender === 'female' ? 'lost_raised_female' : 'lost_raised', $params, body: 'lost_raised_body', data: $data, thread: "lost-{$event->networkId}", urgent: true),
            8 => new Notice($userId, 'lost_found', $params, data: $data, thread: "lost-{$event->networkId}"),
            default => new Notice($userId, 'safety_event', data: $data, silent: true),
        }, $event->recipientIds));
    }

    /** A party leader started an outing: their party hears to scan the code when they meet (S.4). */
    public function outingStarted(OutingStarted $event): void
    {
        $params = ['name' => $event->leaderName, 'day' => $this->day($event->startsAt)];
        $this->sender->send(array_map(
            fn (string $userId) => new Notice($userId, 'outing_started', $params, body: 'outing_started_body', data: ['type' => 'outing_started', 'outingId' => $event->outingId]),
            $event->recipientIds,
        ));
    }

    public function safetyNudge(SafetyNudgeDue $event): void
    {
        $this->sender->send([new Notice($event->userId, 'safety_nudge', data: ['type' => 'safety_nudge', 'networkId' => $event->networkId])]);
    }
}
