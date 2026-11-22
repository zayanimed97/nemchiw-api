<?php

namespace Modules\Safety\Outings;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Parties\Contracts\PartyRoster;
use Modules\Safety\Actions\StoreEvents;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\OutingStarted;

/**
 * An outing reaches the server from the first phone with data: the leader's, or a friend's that
 * holds the key. It is created from what that phone says, then its events are applied. The caller
 * must be in the outing afterwards, or nothing is kept.
 */
final class SyncOuting
{
    public function __construct(
        private readonly StoreEvents $store,
        private readonly PartyRoster $parties,
        private readonly People $people,
    ) {}

    /**
     * @param  array{kind: string, name: string, startsAt: string, endsAt: string, place: ?array{lat: float, lng: float}}  $meta
     * @param  list<string>  $events  base64
     */
    public function __invoke(string $id, string $uploaderId, array $meta, string $key, array $events): int
    {
        $created = false;
        $stored = DB::transaction(function () use ($id, $uploaderId, $meta, $key, $events, &$created) {
            $network = SafetyNetwork::query()->lockForUpdate()->find($id);
            if ($network === null) {
                $network = $this->create($id, $uploaderId, $meta, $key);
                $created = true;
            } elseif ($network->kind !== 'outing' || ! hash_equals((string) base64_decode($network->key), $key)) {
                throw new ApiException(ApiErrorCode::Forbidden, 'Not this outing');
            }
            $isMember = fn () => SafetyMember::query()->where(['network_id' => $id, 'user_id' => $uploaderId])->exists();
            $was = $isMember(); // someone who just left still delivers their own "left"
            $new = ($this->store)($network, $uploaderId, $events);
            if (! $was && ! $isMember()) {
                throw new ApiException(ApiErrorCode::Forbidden, 'Not in this outing');
            }

            return count($new);
        });
        if ($created) {
            $this->tellParty($id, $uploaderId, $meta['startsAt']);
        }

        return $stored;
    }

    private function create(string $id, string $uploaderId, array $meta, string $key): SafetyNetwork
    {
        $ends = CarbonImmutable::parse($meta['endsAt'])->utc();
        Outing::query()->create([
            'id' => $id, 'kind' => $meta['kind'], 'name' => $meta['name'],
            'starts_at' => CarbonImmutable::parse($meta['startsAt'])->utc(),
            'place_lat' => $meta['place']['lat'] ?? null, 'place_lng' => $meta['place']['lng'] ?? null,
            'created_by' => $uploaderId,
        ]);

        return SafetyNetwork::query()->create([
            'id' => $id, 'kind' => 'outing', 'subject_id' => $id, 'organiser_id' => null,
            'key' => base64_encode($key), 'ends_at' => $ends->addHours(ApplyOutingChange::GRACE_HOURS),
        ]);
    }

    /** Only when the leader's own phone created it: a friend's upload tells nobody. */
    private function tellParty(string $id, string $uploaderId, string $startsAt): void
    {
        if (! SafetyMember::query()->where(['network_id' => $id, 'user_id' => $uploaderId, 'member_index' => 0])->exists()) {
            return;
        }
        $already = SafetyMember::query()->where('network_id', $id)->pluck('user_id')->all();
        $recipients = array_values(array_diff($this->parties->inMembersLedBy($uploaderId), $already));
        if ($recipients === []) {
            return;
        }
        $name = (string) ($this->people->publicProfiles([$uploaderId])[$uploaderId]['firstName'] ?? '');
        event(new OutingStarted($id, $name, $startsAt, $recipients));
    }
}
