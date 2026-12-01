<?php

namespace Modules\Chat\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Chat\Models\Conversation;
use Modules\Chat\Services\Conversations;
use Modules\Identity\Contracts\People;
use Modules\Shared\Events\CarChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Trips\Contracts\TripRequests;

/**
 * One group chat per car, opened by the first accepted ride. The driver writes (camper_id), the
 * driver's own party reads; each rider party's leader writes and its members read. Leaving drops
 * them; the car going closes it (still readable). Names only, never phone numbers.
 */
final class FollowCar
{
    public function __construct(
        private readonly TripRequests $requests,
        private readonly Conversations $conversations,
        private readonly People $people,
    ) {}

    /** Someone who leaves a party, or is removed from it, leaves every car chat of that trip too. */
    public function requestChanged(RequestChanged $event): void
    {
        if (! in_array($event->change, ['member_left', 'member_removed'], true) || $event->note === null) {
            return;
        }
        Conversation::query()->where('trip_id', $event->tripId)->whereNotNull('car_id')->get()
            ->each(function (Conversation $conversation) use ($event) {
                $gone = DB::table('conversation_readers')->where('conversation_id', $conversation->id)
                    ->where('user_id', $event->note)->delete();
                if ($gone > 0) {
                    $this->conversations->announce($conversation, 'member.removed', ['userId' => (string) $event->note]);
                }
            });
    }

    public function handle(CarChanged $event): void
    {
        $conversation = Conversation::query()->where('car_id', $event->carId)->first();
        if ($event->change === 'accepted') {
            $conversation ??= $this->open($event);
            if ($conversation === null) {
                return;
            }
            $rider = $this->addRider($conversation, (string) $event->requestId);
            $ride = $event->rideId === null ? null : $this->requests->ride($event->rideId);
            $this->conversations->system($conversation, 'car_joined', ['name' => $this->name($rider), 'seats' => (int) ($ride['seats'] ?? 0)], $rider);

            return;
        }
        if ($conversation === null) {
            return;
        }
        match ($event->change) {
            'left', 'rider_removed', 'ended' => $this->dropRider($conversation, $event),
            'shrunk' => $this->conversations->system($conversation, 'car_shrunk', [
                'name' => $this->name($this->leaderOf((string) $event->requestId)),
                'seats' => (int) ($this->requests->ride((string) $event->rideId)['seats'] ?? 0),
            ], null),
            'edited' => $this->conversations->system($conversation, 'car_edited', ['seats' => (int) ($this->requests->car($event->carId)['seats'] ?? 0)], $event->driverId),
            'removed' => $this->close($conversation, $event),
            default => null,
        };
    }

    private function open(CarChanged $event): ?Conversation
    {
        $car = $this->requests->car($event->carId);
        $trip = $this->requests->trip($event->tripId);
        if ($car === null || $trip === null) {
            return null;
        }
        $conversation = Conversation::query()->create([
            'car_id' => $event->carId,
            'trip_id' => $event->tripId,
            'camper_id' => $event->driverId,
            'organiser_id' => null,
            'trip_title' => Str::limit($trip['title'], 117),
            'trip_kind' => 'car',
            'trip_starts_at' => CarbonImmutable::parse($trip['startsAt']),
        ]);
        $own = $this->requests->context([$car['requestId']])[$car['requestId']]['memberIds'] ?? [];
        $this->addReaders($conversation, array_values(array_diff($own, [$event->driverId])), false);

        return $conversation;
    }

    /** @return string|null the rider party's leader */
    private function addRider(Conversation $conversation, string $requestId): ?string
    {
        $context = $this->requests->context([$requestId])[$requestId] ?? null;
        if ($context === null) {
            return null;
        }
        $this->addReaders($conversation, array_values(array_diff($context['memberIds'], [$context['leaderId']])), false);
        $this->addReaders($conversation, [$context['leaderId']], true);

        return $context['leaderId'];
    }

    private function dropRider(Conversation $conversation, CarChanged $event): void
    {
        $context = $this->requests->context([(string) $event->requestId])[(string) $event->requestId] ?? null;
        $leader = $context['leaderId'] ?? null;
        $key = ['left' => 'car_left', 'rider_removed' => 'car_rider_removed', 'ended' => 'car_ride_ended'][$event->change];
        $this->conversations->system($conversation, $key, ['name' => $this->name($leader)], $event->change === 'left' ? $leader : $event->driverId);
        // Someone still riding in this car with another of their requests keeps it (never happens today: one request per trip).
        foreach ($context['memberIds'] ?? [] as $userId) {
            DB::table('conversation_readers')->where('conversation_id', $conversation->id)->where('user_id', $userId)->delete();
            $this->conversations->announce($conversation, 'member.removed', ['userId' => $userId]);
        }
    }

    private function close(Conversation $conversation, CarChanged $event): void
    {
        $this->conversations->system($conversation, 'car_removed', ['name' => $this->name($event->driverId)], $event->by === 'driver' ? $event->driverId : null);
        $conversation->forceFill(['closes_at' => now()])->save();
    }

    /** @param list<string> $userIds */
    private function addReaders(Conversation $conversation, array $userIds, bool $canWrite): void
    {
        foreach ($userIds as $userId) {
            if ($userId === $conversation->camper_id) {
                continue;
            }
            DB::table('conversation_readers')->updateOrInsert(
                ['conversation_id' => $conversation->id, 'user_id' => $userId],
                ['can_write' => $canWrite],
            );
        }
    }

    private function leaderOf(string $requestId): ?string
    {
        return $this->requests->context([$requestId])[$requestId]['leaderId'] ?? null;
    }

    private function name(?string $userId): string
    {
        return $userId === null ? '' : (string) ($this->people->publicProfiles([$userId])[$userId]['firstName'] ?? '');
    }
}
