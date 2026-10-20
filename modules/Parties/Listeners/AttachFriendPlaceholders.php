<?php

namespace Modules\Parties\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Parties\Models\FriendRequest;
use Modules\Shared\Events\ContactConfirmed;
use Modules\Shared\Events\FriendRequestChanged;

/**
 * A phone or email became someone's: every friend request waiting for it is delivered. Safe to run
 * twice (providers confirm again at each sign-in): the second run finds no placeholder. A request
 * from the person themselves, from an existing friend, or with a live request between the two
 * already in place is dropped instead.
 */
final class AttachFriendPlaceholders
{
    public function handle(ContactConfirmed $event): void
    {
        $ids = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)
            ->where('contact_hash', $event->contactHash)->whereNull('to_id')->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $event) {
                $row = FriendRequest::query()->live()->where('state', FriendRequest::PENDING)
                    ->where('contact_hash', $event->contactHash)->whereNull('to_id')->lockForUpdate()->find($id);
                if ($row === null) {
                    return;
                }
                $friends = DB::table('friendships')->where('user_id', $event->userId)->where('friend_id', $row->from_id)->exists();
                $either = FriendRequest::query()->live()->whereKeyNot($row->id)
                    ->where(fn ($q) => $q->where(fn ($w) => $w->where('from_id', $row->from_id)->where('to_id', $event->userId))
                        ->orWhere(fn ($w) => $w->where('from_id', $event->userId)->where('to_id', $row->from_id)))
                    ->exists();
                if ($row->from_id === $event->userId || $friends || $either) {
                    $row->delete();

                    return;
                }
                $row->forceFill(['to_id' => $event->userId, 'contact_hash' => null, 'contact_masked' => null])->save();
                event(new FriendRequestChanged($row->id, $row->from_id, $event->userId, 'requested'));
            });
        }
    }
}
