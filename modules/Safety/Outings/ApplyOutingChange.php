<?php

namespace Modules\Safety\Outings;

use Carbon\CarbonImmutable;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;

/**
 * An outing changed (kind 12, already checked: the leader, or a member leaving). The newest end or
 * "ended" wins; removing and leaving take the person out (they lose the key on their next refresh).
 */
final class ApplyOutingChange
{
    /** The network stays open this long after the outing's end, like trips. */
    public const GRACE_HOURS = 2;

    /** The end can move at most this far from now. */
    public const MAX_DAYS_AHEAD = 3;

    public function __invoke(SafetyNetwork $network, array $e): void
    {
        $text = (string) $e['text'];
        if ($text === 'left') {
            SafetyMember::query()->where(['network_id' => $network->id, 'member_index' => $e['author']])->delete();

            return;
        }
        if (preg_match('/^removed:(\d{1,3})$/', $text, $m)) {
            if ((int) $m[1] !== 0) {
                SafetyMember::query()->where(['network_id' => $network->id, 'member_index' => (int) $m[1]])->delete();
            }

            return;
        }
        $outing = Outing::query()->find($network->id);
        if ($outing === null || ($outing->end_changed_at !== null && $outing->end_changed_at > $e['at'])) {
            return;
        }
        if ($text === 'ended') {
            $ends = CarbonImmutable::now();
        } elseif (str_starts_with($text, 'end:') && ($end = $this->time(substr($text, 4))) !== null) {
            $ends = $end->min(CarbonImmutable::now()->addDays(self::MAX_DAYS_AHEAD))->addHours(self::GRACE_HOURS);
        } else {
            return;
        }
        $network->forceFill(['ends_at' => $ends, 'ended_notified_at' => null])->save();
        $outing->forceFill(['end_changed_at' => $e['at']])->save();
    }

    private function time(string $iso): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($iso);
        } catch (\Throwable) {
            return null;
        }
    }
}
