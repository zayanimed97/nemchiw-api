<?php

namespace Modules\Parties\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Parties\Models\FriendRequest;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\ContactHash;

/** "Is this phone or email on Nemchiw?" for adding a friend, no party needed. Answers the public card or not_found. */
final class LookupFriend
{
    public function __construct(private readonly People $people, private readonly LookupLimiter $limiter) {}

    /** @return array{person: array<string, mixed>, blocked: 'self'|'friend'|'requested'|null} */
    public function handle(string $callerId, string $contact): array
    {
        $this->limiter->hit($callerId);

        $normalised = ContactHash::normalise($contact);
        $found = $normalised === null ? null : $this->people->findByContact($normalised);
        $person = $found === null ? null : ($this->people->publicProfiles([$found])[$found] ?? null);
        if ($person === null) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }

        $blocked = null;
        if ($found === $callerId) {
            $blocked = 'self';
        } elseif (DB::table('friendships')->where('user_id', $callerId)->where('friend_id', $found)->exists()) {
            $blocked = 'friend';
        } elseif (FriendRequest::query()->live()->where('from_id', $callerId)->where('to_id', $found)->exists()) {
            $blocked = 'requested';
        }

        return ['person' => $person, 'blocked' => $blocked];
    }
}
