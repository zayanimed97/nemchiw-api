<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Outings\ApplyOutingChange;
use Modules\Safety\Outings\ApplyOutingEvents;
use Modules\Safety\Outings\OutingCrypto;
use Modules\Safety\Support\EventCodec;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\SafetyEventStored;
use Modules\Shared\Events\SafetyRosterChanged;

/**
 * Keeps the alarm and lost events a phone carried. An event is kept when it checks out with the network
 * key and its author's own secret (a lost or a path only from the hiker themselves), isn't more than 5 minutes in the future, and is new. Anything else is
 * skipped, never an error: a phone uploads whatever it heard. Each new event is pushed to the other
 * members once.
 */
final class StoreEvents
{
    private const FUTURE_SLACK_SECONDS = 300;

    /** Lost (7) and its path (9): only the hiker says they're lost, and only they send their path. */
    private const FOR_YOURSELF = [7, 9];

    public function __construct(
        private readonly People $people,
        private readonly ApplyAlarm $alarms,
        private readonly ApplyOutingEvents $outings,
        private readonly ApplyOutingChange $outingChange,
    ) {}

    /**
     * @param  list<string>  $events  base64
     * @return list<array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string}> the new ones
     */
    /**
     * @param  list<string>  $events  base64
     * @param  (callable(): bool)|null  $allowed  outings: asked once the roster is applied; false refuses the rest
     */
    public function __invoke(SafetyNetwork $network, string $uploaderId, array $events, ?callable $allowed = null): array
    {
        $key = base64_decode($network->key, true) ?: '';
        $isOuting = $network->kind === 'outing';
        $maxKind = $isOuting ? 13 : 9;
        $limit = now()->getTimestamp() + self::FUTURE_SLACK_SECONDS;
        $new = [];
        $lostAnnouncements = [];

        // Oldest first, so a lost lands before its path whatever order the phone sent them in.
        $decoded = [];
        foreach ($events as $base64) {
            $bytes = base64_decode($base64, true);
            $e = $bytes === false ? null : EventCodec::decode($bytes, $key, $network->id);
            if ($e !== null) {
                $decoded[] = [$e, $bytes, $base64];
            }
        }
        // Within a second a lost comes first: the phone sends it and its path in the same second.
        usort($decoded, fn ($a, $b) => [$a[0]['at'], $a[0]['kind'] === 7 ? 0 : 1, $a[0]['id']] <=> [$b[0]['at'], $b[0]['kind'] === 7 ? 0 : 1, $b[0]['id']]);

        // Outings (S.4): joins and member events build the roster first; a join is never kept.
        $joined = [];
        if ($isOuting) {
            $roster = array_values(array_filter($decoded, fn ($d) => in_array($d[0]['kind'], [10, 11], true)));
            $joined = ($this->outings)($network, array_map(fn ($d) => [$d[0], $d[1]], $roster));
            $decoded = array_values(array_filter($decoded, fn ($d) => $d[0]['kind'] < 10 || $d[0]['kind'] > 11));
            if ($allowed !== null && ! $allowed()) {
                throw new ApiException(ApiErrorCode::Forbidden, 'Not in this outing');
            }
        }
        $members = SafetyMember::query()->where('network_id', $network->id)->get()->keyBy('member_index');

        foreach ($decoded as [$e, $bytes, $base64]) {
            $author = $members->get($e['author']);
            // Outing changes and care notes say who spoke with a signature: the leader's key for a
            // change, the member's own for "left" and care (the network key is in every QR, review C2).
            $said = $isOuting && $author !== null && in_array($e['kind'], [12, 13], true) ? $this->signedBy($network, $author, $e) : $e['text'];
            if ($author === null || $e['at'] > $limit || $e['kind'] < 1 || $e['kind'] > $maxKind
                || ($isOuting && in_array($e['kind'], [12, 13], true) && $said === null)
                || ($e['kind'] === 12 && $e['author'] !== 0 && $said !== 'left')
                || (in_array($e['kind'], self::FOR_YOURSELF, true) && $e['author'] !== $e['target'])
                || ($e['kind'] === 7 && $this->openLostOf($network->id, $e['target']) !== null)
                || ($e['kind'] === 9 && $this->openLostOf($network->id, $e['target']) !== $e['ref'])
                || ! EventCodec::memberMacValid($e, base64_decode($author->secretOrNew(), true) ?: '')) {
                continue;
            }
            try {
                SafetyEvent::query()->create([
                    'id' => $e['id'], 'network_id' => $network->id, 'kind' => $e['kind'],
                    'author_index' => $e['author'], 'target_index' => $e['target'], 'ref' => $e['ref'],
                    'at' => CarbonImmutable::createFromTimestamp($e['at']), 'text' => $e['text'],
                    'bytes' => $bytes, 'uploaded_by' => $uploaderId, 'received_at' => now(),
                ]);
            } catch (QueryException) {
                continue; // already held: another phone carried it first
            }
            $new[] = array_diff_key($e, ['signed' => true, 'memberMac' => true]);
            if ($e['kind'] === 12) {
                ($this->outingChange)($network, ['text' => $said] + $e);
            }
            if ($e['kind'] === 7) {
                $lostAnnouncements[] = [$e, $base64]; // rung below, only if still open
            } else {
                $this->announce($network, $members, $e, $base64);
            }
        }

        // Lost and found carried up together (found by Bluetooth, uploaded later): nobody is rung for it.
        foreach ($lostAnnouncements as [$e, $base64]) {
            if (! SafetyEvent::query()->where(['network_id' => $network->id, 'kind' => 8, 'ref' => $e['id']])->exists()) {
                $this->announce($network, $members, $e, $base64);
            }
        }

        if ($new !== []) {
            ($this->alarms)($network);
        }
        if ($joined !== []) {
            $before = $members->pluck('user_id')->map(fn ($id) => (string) $id)->diff($joined)->values()->all();
            if ($before !== []) {
                event(new SafetyRosterChanged($network->id, $before));
            }
        }

        return $new;
    }

    /** The text without its signature when the right phone signed it; null otherwise. */
    private function signedBy(SafetyNetwork $network, SafetyMember $author, array $e): ?string
    {
        $leader = ApplyOutingEvents::leaderKey($network->id);
        // "left" is the member's own; any other change is the leader's; care notes are their author's.
        $own = ApplyOutingEvents::memberKey($network->id, (string) $author->user_id);
        $head = OutingCrypto::head($network->id, $e);
        $text = (string) $e['text'];
        if ($e['kind'] === 13) {
            return $own === null ? null : OutingCrypto::signedPayload($head, $text, $own);
        }
        $asOwn = $own === null ? null : OutingCrypto::signedPayload($head, $text, $own);
        if ($asOwn === 'left') {
            return 'left';
        }

        return $e['author'] === 0 && $leader !== null ? OutingCrypto::signedPayload($head, $text, $leader) : null;
    }

    /** The id of this person's open lost (a lost with no found for it), if any. */
    private function openLostOf(string $networkId, int $target): ?string
    {
        $found = SafetyEvent::query()->where(['network_id' => $networkId, 'kind' => 8])->pluck('ref')->all();

        return SafetyEvent::query()->where(['network_id' => $networkId, 'kind' => 7, 'target_index' => $target])
            ->whereNotIn('id', $found)->orderByDesc('at')->value('id');
    }

    /** @param  Collection<int, SafetyMember>  $members */
    private function announce(SafetyNetwork $network, $members, array $e, string $base64): void
    {
        $authorId = $members->get($e['author'])?->user_id;
        $targetId = $members->get($e['target'])?->user_id;
        $names = $this->people->publicProfiles(array_values(array_filter([$authorId, $targetId])));
        $recipients = $members->sortBy('member_index')->pluck('user_id')->reject(fn ($id) => $id === $authorId)->values()->all();

        event(new SafetyEventStored(
            $network->id, $e['kind'], $base64, $recipients,
            $targetId === null ? null : ($names[$targetId]['firstName'] ?? null),
            $authorId === null ? null : ($names[$authorId]['firstName'] ?? null),
            $targetId === null ? null : ($names[$targetId]['gender'] ?? null),
        ));
    }
}
