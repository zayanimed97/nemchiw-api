<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyStatus;
use Modules\Safety\Support\StatusCodec;

/**
 * Keeps the newest status per member from a phone's table. Entries that don't check out (bad
 * MAC, unknown member, more than 5 minutes in the future) are skipped, never an error: a phone
 * uploads whatever it heard.
 */
final class StoreStatuses
{
    private const FUTURE_SLACK_SECONDS = 300;

    /**
     * @param  list<string>  $entries  base64
     * @return list<int> member indexes whose status got newer
     */
    public function __invoke(SafetyNetwork $network, string $viaUserId, array $entries): array
    {
        $key = base64_decode($network->key, true) ?: '';
        $indexes = SafetyMember::query()->where('network_id', $network->id)->pluck('member_index')->all();
        $limit = now()->getTimestamp() + self::FUTURE_SLACK_SECONDS;
        $newer = [];

        foreach ($entries as $entry) {
            $s = StatusCodec::decode(base64_decode($entry, true) ?: '', $key, $network->id);
            if ($s === null || ! in_array($s['index'], $indexes, true) || $s['statusAt'] > $limit) {
                continue;
            }
            $stored = DB::transaction(function () use ($network, $s, $viaUserId) {
                $current = SafetyStatus::query()->where(['network_id' => $network->id, 'member_index' => $s['index']])->lockForUpdate()->first();
                if ($current !== null && $current->status_at->getTimestamp() >= $s['statusAt']) {
                    return false;
                }
                // Sharing off: the fact is kept, nothing else about the phone.
                if ($s['sharingOff']) {
                    $s = [...$s, 'battery' => null, 'charging' => false, 'hasData' => false, 'lat' => null, 'lng' => null, 'accuracyM' => null, 'positionAt' => null];
                }
                $row = [
                    'status_at' => CarbonImmutable::createFromTimestamp($s['statusAt']),
                    'battery' => $s['battery'], 'charging' => $s['charging'], 'has_data' => $s['hasData'],
                    'sharing_off' => $s['sharingOff'], 'lat' => $s['lat'], 'lng' => $s['lng'], 'accuracy_m' => $s['accuracyM'],
                    'position_at' => $s['positionAt'] === null ? null : CarbonImmutable::createFromTimestamp($s['positionAt']),
                    'via_user_id' => $viaUserId, 'received_at' => now(),
                ];
                $current === null
                    ? SafetyStatus::query()->insert(['network_id' => $network->id, 'member_index' => $s['index'], ...$row])
                    : SafetyStatus::query()->where(['network_id' => $network->id, 'member_index' => $s['index']])->update($row);

                return true;
            });
            if ($stored) {
                $newer[] = $s['index'];
            }
        }

        return array_values(array_unique($newer));
    }
}
