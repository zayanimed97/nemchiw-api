<?php

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Parties\Models\Party;
use Modules\Parties\Models\PartyMember;
use Modules\Trips\Contracts\TripRequests;

function partyAs($test, User $user): mixed
{
    return $test->withToken(tokenFor($user));
}

/** A party the leader created through the API. */
function makeParty($test, User $leader): Party
{
    $id = partyAs($test, $leader)->postJson('/api/v1/parties')->assertCreated()->json('id');

    return Party::query()->findOrFail($id);
}

/** A person invited by id who has answered `in`. */
function joinParty($test, Party $party, User $member): void
{
    partyAs($test, User::find($party->leader_id))->postJson("/api/v1/parties/{$party->id}/invites", ['userId' => $member->id])->assertOk();
    partyAs($test, $member)->postJson("/api/v1/parties/{$party->id}/accept")->assertOk();
}

function memberRow(Party $party, User $user): ?PartyMember
{
    return PartyMember::query()->where('party_id', $party->id)->where('user_id', $user->id)->first();
}

/** A TripRequests stand-in that records the party calls Parties makes (Task 5 links real requests). */
function fakeTripRequests(): object
{
    $fake = new class implements TripRequests
    {
        /** @var list<array{string, mixed}> */
        public array $calls = [];

        public function context(array $requestIds): array
        {
            return [];
        }

        public function summaries(array $tripIds): array
        {
            return [];
        }

        public function trip(string $tripId): ?array
        {
            return null;
        }

        public function car(string $carId): ?array
        {
            return null;
        }

        public function ride(string $rideId): ?array
        {
            return null;
        }

        public function requestsOfTrip(string $tripId, array $statuses): array
        {
            return [];
        }

        public function blockingRequestFor(string $tripId, string $userId): ?string
        {
            return null;
        }

        public function removePartyMember(string $requestId, string $userId, string $by): void
        {
            $this->calls[] = ['removePartyMember', [$requestId, $userId, $by]];
        }

        public function changeLeader(string $requestId, string $leaderId): void
        {
            $this->calls[] = ['changeLeader', [$requestId, $leaderId]];
        }

        public function partyIdOf(string $requestId): ?string
        {
            return null;
        }

        public function withdrawForParty(string $requestId): void
        {
            $this->calls[] = ['withdrawForParty', [$requestId]];
        }

        public function sharedTrips(string $a, string $b): array
        {
            return [];
        }

        public function sharedTripCounts(string $userId, array $otherIds): array
        {
            return array_fill_keys($otherIds, 0);
        }

        public function reviewable(string $tripId, string $userId): ?array
        {
            return null;
        }

        public function finishedEndingBetween(CarbonImmutable $from, CarbonImmutable $to): array
        {
            return [];
        }

        public function wentTo(string $kind, string $placeId): int
        {
            return 0;
        }

        public function seriesOf(string $tripId): ?string
        {
            return null;
        }

        public function tripIdsOfSeries(string $seriesId): array
        {
            return [];
        }

        public function scannedMembers(string $requestId): ?array
        {
            return null;
        }

        public function camperHistory(string $userId): array
        {
            return ['tripsJoined' => 0, 'staysJoined' => 0, 'withdrawals' => ['pending' => 0, 'accepted' => 0, 'joined' => 0]];
        }
    };
    app()->instance(TripRequests::class, $fake);

    return $fake;
}

/** A member who answered `in` at a given moment, so the handover order is fixed. */
function joinPartyAt($test, Party $party, User $member, string $answeredAt): void
{
    joinParty($test, $party, $member);
    memberRow($party, $member)->forceFill(['answered_at' => $answeredAt])->save();
}
