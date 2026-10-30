<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Contracts\Stays;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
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
    ) {}

    public function __invoke(string $kind, string $subjectId): ?SafetyNetwork
    {
        $context = $kind === 'trip' ? $this->tripContext($subjectId) : $this->stayContext($subjectId);
        if ($context === null) {
            return null;
        }

        $joined = [];
        $network = DB::transaction(function () use ($kind, $subjectId, $context, &$joined) {
            $network = SafetyNetwork::query()->lockForUpdate()->firstOrCreate(
                ['kind' => $kind, 'subject_id' => $subjectId],
                [
                    'organiser_id' => $context['organiserId'],
                    'key' => base64_encode(random_bytes(32)),
                    'ends_at' => CarbonImmutable::parse($context['endsAt'])->utc()->addHours(self::GRACE_HOURS),
                ],
            );
            $known = SafetyMember::query()->where('network_id', $network->id)->pluck('member_index', 'user_id');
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
                    'scanned_at' => $userId === $context['organiserId'] ? null : now(),
                ]);
                $known->put($userId, $next - 1);
                $joined[] = $userId;
            }

            return $network;
        });
        // Contacts set before safety existed are asked at the person's first scan.
        foreach ($joined as $userId) {
            if (! SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->exists()) {
                ($this->link)($userId);
            }
        }

        return $network;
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

        return ['organiserId' => $trip['organiserId'], 'endsAt' => $trip['endsAt'], 'memberIds' => array_column($members, 'userId')];
    }

    /** @return array{organiserId: ?string, endsAt: string, memberIds: list<string>}|null */
    private function stayContext(string $bookingId): ?array
    {
        $stay = $this->stays->safetyContext($bookingId);

        return $stay === null ? null : ['organiserId' => $stay['managerId'], 'endsAt' => $stay['endsAt'], 'memberIds' => $stay['memberIds']];
    }
}
