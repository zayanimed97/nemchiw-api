<?php

namespace Modules\Parties\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Parties\Models\FriendRequest;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\FriendRequestChanged;
use Modules\Shared\Support\ContactHash;
use Modules\Shared\Support\Iso;
use Modules\Trips\Contracts\TripRequests;

/**
 * Asking someone to be friends. A decline is silent (the sender keeps seeing a waiting request); requests lapse after 30 days.
 * Cancelling only withdraws: until the 30 days are up, asking again brings the same request back, never a new push.
 */
final class FriendRequests
{
    public function __construct(
        private readonly People $people,
        private readonly LookupLimiter $limiter,
        private readonly Friends $friends,
        private readonly TripRequests $trips,
    ) {}

    public function send(string $fromId, ?string $toId, ?string $contact): FriendRequest
    {
        $this->limiter->hit($fromId); // every ask counts: by contact it is a lookup, by id it may push

        return DB::transaction(function () use ($fromId, $toId, $contact) {
            $hash = $masked = null;
            if ($toId === null) {
                $normalised = ContactHash::normalise((string) $contact);
                if ($normalised === null) {
                    throw new ApiException(ApiErrorCode::Validation, 'Enter a Tunisian phone number or an email');
                }
                $toId = $this->people->findByContact($normalised);
                if ($toId === null) {
                    $hash = ContactHash::of($normalised);
                    $masked = ContactHash::mask($normalised);
                }
            } elseif ($this->people->publicProfiles([$toId]) === []) {
                throw new ApiException(ApiErrorCode::NotFound, 'Not found');
            }

            if ($toId === $fromId) {
                throw new ApiException(ApiErrorCode::SelfFriend, 'You cannot add yourself');
            }
            if ($toId !== null && DB::table('friendships')->where('user_id', $fromId)->where('friend_id', $toId)->exists()) {
                throw new ApiException(ApiErrorCode::AlreadyFriends, 'Already friends');
            }

            if ($toId !== null && DB::table('friendships')->where('user_id', $toId)->where('friend_id', $fromId)->exists()) {
                return $this->restore($fromId, $toId);
            }

            // They already asked: this ask answers theirs, even if an older ask of ours was withdrawn.
            if ($toId !== null) {
                $reverse = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)
                    ->where('from_id', $toId)->where('to_id', $fromId)->lockForUpdate()->first();
                if ($reverse !== null) {
                    $this->accept($fromId, $reverse->id);

                    return $reverse->refresh();
                }
            }

            // A withdrawn request comes back as it was (a declined one stays declined) and nobody is told again.
            $existing = FriendRequest::query()->recent()->where('from_id', $fromId)
                ->when($toId !== null, fn ($q) => $q->where('to_id', $toId), fn ($q) => $q->where('contact_hash', $hash))
                ->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->withdrawn_at !== null) {
                    $existing->update(['withdrawn_at' => null]);
                }

                return $existing;
            }

            $request = FriendRequest::query()->create([
                'from_id' => $fromId, 'to_id' => $toId, 'contact_hash' => $hash, 'contact_masked' => $masked,
                'state' => FriendRequest::PENDING, 'created_at' => now(),
            ]);
            if ($toId !== null) {
                event(new FriendRequestChanged($request->id, $fromId, $toId, 'requested'));
            }

            return $request;
        });
    }

    public function accept(string $userId, string $id): void
    {
        DB::transaction(function () use ($userId, $id) {
            $request = $this->pendingFor($userId, $id);
            $request->update(['state' => FriendRequest::ACCEPTED, 'answered_at' => now()]);
            // A leftover request the other way (e.g. one they declined earlier) is moot now: cancelled so it never lingers.
            FriendRequest::query()->recent()->where('from_id', $userId)->where('to_id', $request->from_id)
                ->update(['state' => FriendRequest::CANCELLED, 'answered_at' => now()]);
            $this->friends->add($request->from_id, $userId, ['kind' => 'added']);
            event(new FriendRequestChanged($request->id, $request->from_id, $userId, 'accepted'));
        });
    }

    public function decline(string $userId, string $id): void
    {
        $changed = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)->where('to_id', $userId)->where('id', $id)
            ->update(['state' => FriendRequest::DECLINED, 'answered_at' => now()]);
        if ($changed === 0) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }
    }

    public function cancel(string $userId, string $id): void
    {
        $changed = FriendRequest::query()->live()->where('from_id', $userId)->where('id', $id)
            ->update(['withdrawn_at' => now()]);
        if ($changed === 0) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }
    }

    /** @return array{incoming: list<array<string, mixed>>, outgoing: list<array<string, mixed>>} */
    public function listFor(string $userId): array
    {
        $incoming = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)->where('to_id', $userId)
            ->whereNotExists(fn ($q) => $q->from('friendships')->where('user_id', $userId)->whereColumn('friend_id', 'friend_requests.from_id'))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $outgoing = FriendRequest::query()->live()->where('from_id', $userId)
            ->where(fn ($q) => $q->whereNull('to_id')->orWhereNotExists(
                fn ($f) => $f->from('friendships')->where('user_id', $userId)->whereColumn('friend_id', 'friend_requests.to_id')
            ))
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        $people = $this->people->publicProfiles(
            $incoming->pluck('from_id')->merge($outgoing->pluck('to_id')->filter())->unique()->values()->all()
        );

        $together = $this->trips->sharedTripCounts($userId, $incoming->pluck('from_id')->map(fn ($id) => (string) $id)->unique()->values()->all());

        return [
            'incoming' => $incoming->filter(fn ($r) => isset($people[$r->from_id]))->map(fn ($r) => [
                'id' => $r->id, 'from' => $people[$r->from_id], 'tripsTogether' => $together[$r->from_id] ?? 0, 'createdAt' => Iso::format($r->created_at),
            ])->values()->all(),
            'outgoing' => $outgoing->map(fn ($r) => $this->outgoing($r, $r->to_id === null ? null : ($people[$r->to_id] ?? null)))->values()->all(),
        ];
    }

    /** @param array<string, mixed>|null $to
     * @return array<string, mixed> */
    public function outgoing(FriendRequest $r, ?array $to): array
    {
        return ['id' => $r->id, 'to' => $to, 'contactMasked' => $r->contact_masked, 'createdAt' => Iso::format($r->created_at)];
    }

    /**
     * They removed the asker one-way but still have them as a friend: put the missing direction back with
     * their reason. Recorded as an accepted request (the response needs one); no push, nothing to answer.
     */
    private function restore(string $fromId, string $toId): FriendRequest
    {
        $reason = DB::table('friendships')->where('user_id', $toId)->where('friend_id', $fromId)->value('reason');
        $this->friends->add($fromId, $toId, json_decode((string) $reason, true) ?? ['kind' => 'added']);
        FriendRequest::query()->recent()->where('from_id', $fromId)->where('to_id', $toId)
            ->update(['state' => FriendRequest::CANCELLED, 'answered_at' => now()]);

        return FriendRequest::query()->create([
            'from_id' => $fromId, 'to_id' => $toId, 'state' => FriendRequest::ACCEPTED, 'created_at' => now(), 'answered_at' => now(),
        ]);
    }

    private function pendingFor(string $userId, string $id): FriendRequest
    {
        $request = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)->where('to_id', $userId)->lockForUpdate()->find($id);
        if ($request === null) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }

        return $request;
    }
}
