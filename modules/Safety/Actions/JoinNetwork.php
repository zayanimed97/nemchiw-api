<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\Stays;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Shared\Events\SafetyRosterChanged;
use Modules\Trips\Contracts\TripRequests;

/**
 * Brings a trip's or stay's network up to date with its scans: created at the first scan with
 * the organiser (or the centre's manager) at index 0, then every scanned person not yet in gets
 * the next free index, in scan order. Safe to call any number of times.
 */
final class JoinNetwork
{
    /** The network runs this long after the trip ends or the stay checks out. */
    private const GRACE_HOURS = 2;

    public function __construct(
        private readonly TripRequests $trips,
        private readonly Stays $stays,
        private readonly LinkEmergencyContact $link,
        private readonly OptIn $optIn,
        private readonly People $people,
    ) {}

    public function __invoke(string $kind, string $subjectId): ?SafetyNetwork
    {
        $context = $kind === 'trip' ? $this->tripContext($subjectId) : $this->stayContext($subjectId);
        if ($context === null) {
            return null;
        }

        $joined = [];
        $before = [];
        $network = DB::transaction(function () use ($kind, $subjectId, $context, &$joined, &$before) {
            $network = SafetyNetwork::query()->lockForUpdate()->firstOrCreate(
                ['kind' => $kind, 'subject_id' => $subjectId],
                [
                    'organiser_id' => $context['organiserId'],
                    'key' => base64_encode(random_bytes(32)),
                    'ends_at' => CarbonImmutable::parse($context['endsAt'])->utc()->addHours(self::GRACE_HOURS),
                ],
            );
            // Formed at the first accept: the dates may have moved since.
            $ends = CarbonImmutable::parse($context['endsAt'])->utc()->addHours(self::GRACE_HOURS);
            if (! $network->ends_at->equalTo($ends)) {
                $network->forceFill(['ends_at' => $ends, 'ended_notified_at' => null])->save();
            }
            $known = SafetyMember::query()->where('network_id', $network->id)->pluck('member_index', 'user_id');
            $before = array_map('strval', $known->keys()->all());
            $next = $known->isEmpty() ? 0 : $known->max() + 1;
            $people = array_values(array_filter([$context['organiserId'], ...$context['memberIds']]));
            foreach (array_unique($people) as $userId) {
                if ($known->has($userId) || $next > 255) {
                    continue;
                }
                SafetyMember::query()->create([
                    'network_id' => $network->id,
                    'user_id' => $userId,
                    'member_index' => $next++,
                    'secret' => base64_encode(random_bytes(32)),
                    'scanned_at' => $userId === $context['organiserId'] ? null : now(),
                ]);
                $known->put($userId, $next - 1);
                $joined[] = $userId;
            }

            return $network;
        });
        // The base contact is asked once someone is actually scanned, not at the first accept.
        if ($kind === 'trip' && $context['memberIds'] !== []) {
            $this->linkTripContact($network, $context);
        }
        // The phones already in fetch the list again, so they can name the newcomer at camp.
        if ($joined !== [] && $before !== []) {
            event(new SafetyRosterChanged($network->id, $before));
        }
        // Contacts set before safety existed are asked at the person's first scan. The organiser's
        // (or manager's) too, when the network forms: a danger alarm on the trip reaches them.
        foreach ($joined as $userId) {
            if (! SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->exists()) {
                ($this->link)($userId);
            }
        }

        return $network;
    }

    /**
     * Something changed on a trip or stay that already has a network: people who left are taken
     * out (they lose the key on their next refresh), and a cancelled one simply ends now.
     */
    public function sync(string $kind, string $subjectId): void
    {
        $network = SafetyNetwork::query()->where(['kind' => $kind, 'subject_id' => $subjectId])->first();
        $context = $network === null ? null : ($kind === 'trip' ? $this->tripContext($subjectId) : $this->stayContext($subjectId));
        if ($network === null || $context === null) {
            return;
        }
        $keep = array_values(array_filter([$context['organiserId'], ...$context['memberIds']]));
        SafetyMember::query()->where('network_id', $network->id)->whereNotIn('user_id', $keep)->delete();
        if (($context['cancelled'] ?? false) || $context['memberIds'] === []) {
            if ($network->ends_at->isFuture()) {
                $network->forceFill(['ends_at' => now()])->save();
            }

            return;
        }
        if ($kind === 'trip') {
            $this->linkTripContact($network, $context);
        }
    }

    /** The organiser's base contact for this trip: linked once, asked once (unless already confirmed). */
    private function linkTripContact(SafetyNetwork $network, array $context): void
    {
        $contact = $context['contact'] ?? null;
        $existing = SafetyLink::query()->where(['kind' => 'trip_contact', 'subject_id' => $network->subject_id])->first();
        if ($contact === null) {
            $existing?->delete();

            return;
        }
        if ($existing !== null && $existing->phone === $contact['phone']) {
            return;
        }
        SafetyLink::query()->updateOrCreate(
            ['user_id' => (string) $network->organiser_id, 'kind' => 'trip_contact', 'subject_id' => $network->subject_id],
            ['phone' => $contact['phone'], 'name' => $contact['name'], 'locale' => $contact['locale']],
        );
        $recipient = SafetyRecipient::query()->find($contact['phone']);
        if ($recipient?->state === 'confirmed') {
            return;
        }
        SafetyRecipient::query()->updateOrCreate(['phone' => $contact['phone']], ['state' => 'pending', 'paused_until' => null]);
        $this->optIn->tripContact($contact['phone'], (string) ($context['organiserName'] ?? ''), (string) ($context['title'] ?? ''), SafetyRecipient::localeOf($contact['phone']));
    }

    /** @return array{organiserId: ?string, endsAt: string, memberIds: list<string>}|null */
    private function tripContext(string $tripId): ?array
    {
        $trip = $this->trips->trip($tripId);
        if ($trip === null) {
            return null;
        }
        $members = [];
        foreach ($this->trips->requestsOfTrip($tripId, ['joined']) as $request) {
            foreach ($this->trips->scannedMembers($request['requestId'])['members'] ?? [] as $member) {
                $members[] = $member;
            }
        }
        usort($members, fn ($a, $b) => [$a['scannedAt'], $a['userId']] <=> [$b['scannedAt'], $b['userId']]);

        $organiserName = $this->people->publicProfiles([$trip['organiserId']])[$trip['organiserId']]['firstName'] ?? null;

        return [
            'organiserId' => $trip['organiserId'], 'endsAt' => $trip['endsAt'], 'memberIds' => array_column($members, 'userId'),
            'contact' => $trip['contact'] ?? null, 'title' => $trip['title'], 'organiserName' => $organiserName,
            'cancelled' => $trip['status'] === 'cancelled',
        ];
    }

    /** @return array{organiserId: ?string, endsAt: string, memberIds: list<string>}|null */
    private function stayContext(string $bookingId): ?array
    {
        $stay = $this->stays->safetyContext($bookingId);

        return $stay === null ? null : ['organiserId' => $stay['managerId'], 'endsAt' => $stay['endsAt'], 'memberIds' => $stay['memberIds']];
    }
}
