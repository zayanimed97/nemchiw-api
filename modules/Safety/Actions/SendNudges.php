<?php

namespace Modules\Safety\Actions;

use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Models\SafetyStatus;
use Modules\Shared\Events\SafetyNudgeDue;

/**
 * A phone that was sharing and has been silent for 30 minutes gets one push to its owner, at most
 * every 2 hours: on iOS a swiped-away app can't restart itself. It is a note to the person, never
 * an alarm to anyone else.
 */
final class SendNudges
{
    private const QUIET_MINUTES = 30;

    private const EVERY_HOURS = 2;

    public function __invoke(): int
    {
        $sent = 0;
        foreach (SafetyNetwork::query()->where('ends_at', '>', now())->get() as $network) {
            $statuses = SafetyStatus::query()->where('network_id', $network->id)->get()->keyBy('member_index');
            foreach (SafetyMember::query()->where('network_id', $network->id)->get() as $member) {
                $status = $statuses[$member->member_index] ?? null;
                $quiet = $status !== null && ! $status->sharing_off && $status->status_at->lt(now()->subMinutes(self::QUIET_MINUTES));
                $due = $member->last_nudged_at === null || $member->last_nudged_at->lt(now()->subHours(self::EVERY_HOURS));
                if (! $quiet || ! $due || ! SafetySetting::of($member->user_id)->sharing) {
                    continue;
                }
                $member->forceFill(['last_nudged_at' => now()])->save();
                event(new SafetyNudgeDue($member->user_id, $network->id));
                $sent++;
            }
        }

        return $sent;
    }
}
