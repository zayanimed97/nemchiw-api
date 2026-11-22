<?php

namespace Modules\Safety\Outings;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Safety\Actions\LinkEmergencyContact;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyLink;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Support\EventCodec;

/**
 * The roster of an outing, built from what phones carried: join requests (10) open the newcomer's
 * sealed secret once their pass, proof and age check out; the leader's member events (11) give an
 * index. Same rules as the app's roster.ts. Anything that doesn't check out is skipped.
 */
final class ApplyOutingEvents
{
    public const MAX_PEOPLE = 20;

    public function __construct(private readonly People $people, private readonly LinkEmergencyContact $link) {}

    /**
     * @param  list<array{0: array, 1: string}>  $events  decoded event and its bytes, kinds 10 and 11 only
     * @return list<string> the user ids added
     */
    public function __invoke(SafetyNetwork $network, array $events): array
    {
        $joins = array_values(array_filter($events, fn ($e) => $e[0]['kind'] === 10));
        $members = array_values(array_filter($events, fn ($e) => $e[0]['kind'] === 11));
        foreach ($joins as [$e]) {
            $this->join($network, $e);
        }
        usort($members, fn ($a, $b) => [$a[0]['at'], $a[0]['id']] <=> [$b[0]['at'], $b[0]['id']]);
        $added = [];
        foreach ($members as [$e, $bytes]) {
            if (($userId = $this->member($network, $e, $bytes)) !== null) {
                $added[] = $userId;
                // As at a trip scan: a contact set before is asked now, once.
                if (! SafetyLink::query()->where(['user_id' => $userId, 'kind' => 'emergency'])->exists()) {
                    ($this->link)($userId);
                }
            }
        }

        return $added;
    }

    private function join(SafetyNetwork $network, array $e): void
    {
        $join = $e['text'] === null ? null : OutingCrypto::readJoinText($e['text']);
        $pass = $join === null ? null : OutingCrypto::readPass($join['pass']);
        if ($pass === null || $e['author'] !== 255 || ! $pass['adult'] || $pass['expiresAt'] < $e['at']
            || ! OutingCrypto::proofValid($network->id, $e['id'], $e['at'], $join['proof'], $pass['publicKey'])
            || ! $this->allowed($pass['userId'])) {
            return;
        }
        $secret = OutingCrypto::unseal($join['sealed']);
        if ($secret === null) {
            return;
        }
        try {
            DB::table('outing_joins')->insert([
                'network_id' => $network->id, 'user_id' => $pass['userId'],
                'secret' => encrypt(base64_encode($secret), false), 'created_at' => now(),
            ]);
        } catch (QueryException) {
            // The first join request per person wins.
        }
    }

    private function member(SafetyNetwork $network, array $e, string $bytes): ?string
    {
        $pass = $e['text'] === null ? null : OutingCrypto::readPass((string) base64_decode(strtr($e['text'], '-_', '+/'), true));
        if ($pass === null || $e['author'] !== 0 || $e['target'] > 254) {
            return null;
        }
        $userId = $pass['userId'];
        $secret = $this->joinedSecret($network->id, $userId);
        $existing = SafetyMember::query()->where('network_id', $network->id)->get();
        // The leader adds themselves at 0 with their own secret; everyone else is added by index 0.
        $signer = $e['target'] === 0 ? $secret : $existing->firstWhere('member_index', 0)?->secretOrNew();
        if ($secret === null || $signer === null || ! EventCodec::memberMacValid($e, (string) base64_decode($signer))
            || $existing->contains('member_index', $e['target']) || $existing->contains('user_id', $userId)
            || $existing->count() >= self::MAX_PEOPLE || ! $this->allowed($userId)) {
            return null;
        }
        try {
            SafetyMember::query()->create([
                'network_id' => $network->id, 'user_id' => $userId, 'member_index' => $e['target'],
                'secret' => $secret, 'scanned_at' => now(),
            ]);
        } catch (QueryException) {
            return null;
        }
        try {
            // Kept so a phone catching up learns the roster from the events too.
            SafetyEvent::query()->create([
                'id' => $e['id'], 'network_id' => $network->id, 'kind' => 11, 'author_index' => 0,
                'target_index' => $e['target'], 'ref' => $e['ref'], 'at' => CarbonImmutable::createFromTimestamp($e['at']),
                'text' => $e['text'], 'bytes' => $bytes, 'uploaded_by' => $userId, 'received_at' => now(),
            ]);
        } catch (QueryException) {
            // Already held.
        }

        return $userId;
    }

    /** base64 of the secret this person's join request sealed, if one checked out. */
    private function joinedSecret(string $networkId, string $userId): ?string
    {
        $sealed = DB::table('outing_joins')->where(['network_id' => $networkId, 'user_id' => $userId])->value('secret');

        return $sealed === null ? null : (string) decrypt($sealed, false);
    }

    /** An account that exists, isn't banned and is 18 or over today. */
    private function allowed(string $userId): bool
    {
        if (! isset($this->people->publicProfiles([$userId])[$userId])) {
            return false;
        }
        $r = $this->people->readiness($userId);

        return ! $r['tooYoung'] && ! in_array('birthDate', $r['missing'], true);
    }
}
