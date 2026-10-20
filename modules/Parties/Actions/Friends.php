<?php

namespace Modules\Parties\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\Iso;
use Modules\Trips\Contracts\TripRequests;

/** The friendships table: one row per direction. Removing is silent and blocks nothing. */
final class Friends
{
    public function __construct(private readonly People $people, private readonly TripRequests $trips) {}

    /** @param array{kind: string, place?: string} $reason kind: party, trip (with place) or added (a friend request was accepted) */
    public function add(string $a, string $b, array $reason): void
    {
        $now = now();
        foreach ([[$a, $b], [$b, $a]] as [$user, $friend]) {
            DB::table('friendships')->insertOrIgnore([
                'user_id' => $user, 'friend_id' => $friend, 'reason' => json_encode($reason), 'created_at' => $now,
            ]);
        }
    }

    public function remove(string $userId, string $friendId): void
    {
        DB::table('friendships')->where('user_id', $userId)->where('friend_id', $friendId)->delete();
    }

    /** @return list<array{person: array<string, mixed>, reason: mixed, since: string|null, tripsTogether: int}> */
    public function listFor(string $userId): array
    {
        $rows = DB::table('friendships')->where('user_id', $userId)->orderByDesc('created_at')->orderBy('friend_id')->get();
        $people = $this->people->publicProfiles($rows->pluck('friend_id')->all());
        $counts = $this->trips->sharedTripCounts($userId, $rows->pluck('friend_id')->map(fn ($id) => (string) $id)->all());

        return $rows->filter(fn ($r) => isset($people[$r->friend_id]))->map(fn ($r) => $this->row($r, $people[$r->friend_id], $counts[$r->friend_id] ?? 0))->values()->all();
    }

    /** @return array<string, mixed> */
    public function show(string $userId, string $friendId): array
    {
        $row = DB::table('friendships')->where('user_id', $userId)->where('friend_id', $friendId)->first();
        $person = $row === null ? null : ($this->people->publicProfiles([$friendId])[$friendId] ?? null);
        if ($row === null || $person === null) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }
        $trips = $this->trips->sharedTrips($userId, $friendId);

        return $this->row($row, $person, count($trips)) + ['trips' => array_map(fn ($t) => [
            'id' => $t['tripId'], 'title' => $t['title'], 'place' => $t['place'], 'startsAt' => $t['startsAt'],
            'cover' => $t['cover'], 'others' => $t['others'], 'otherName' => $t['otherName'],
        ], $trips)];
    }

    /** @param array<string, mixed> $person
     * @return array{person: array<string, mixed>, reason: mixed, since: string|null, tripsTogether: int} */
    private function row(object $r, array $person, int $together): array
    {
        return [
            'person' => $person,
            'reason' => json_decode($r->reason, true),
            'since' => Iso::format(Carbon::parse($r->created_at)),
            'tripsTogether' => $together,
        ];
    }
}
