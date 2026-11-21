<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Support\EventCodec;
use Modules\Shared\Events\SafetyEventStored;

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

    public function __construct(private readonly People $people, private readonly ApplyAlarm $alarms) {}

    /**
     * @param  list<string>  $events  base64
     * @return list<array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string}> the new ones
     */
    public function __invoke(SafetyNetwork $network, string $uploaderId, array $events): array
    {
        $key = base64_decode($network->key, true) ?: '';
        $members = SafetyMember::query()->where('network_id', $network->id)->get()->keyBy('member_index');
        $limit = now()->getTimestamp() + self::FUTURE_SLACK_SECONDS;
        $new = [];

        foreach ($events as $base64) {
            $bytes = base64_decode($base64, true);
            $e = $bytes === false ? null : EventCodec::decode($bytes, $key, $network->id);
            $author = $e === null ? null : $members->get($e['author']);
            if ($e === null || $author === null || $e['at'] > $limit || $e['kind'] < 1 || $e['kind'] > 9
                || (in_array($e['kind'], self::FOR_YOURSELF, true) && $e['author'] !== $e['target'])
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
            $this->announce($network, $members, $e, $base64);
        }

        if ($new !== []) {
            ($this->alarms)($network);
        }

        return $new;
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
