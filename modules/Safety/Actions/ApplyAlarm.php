<?php

namespace Modules\Safety\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetyRecipient;
use Modules\Safety\Services\Contacts;
use Modules\Safety\Services\NetworkState;
use Modules\Safety\Services\UpdateComposer;
use Modules\Safety\Support\AlarmProjection;

/**
 * Tells the outside world about a network's alarms, once each. A danger message goes out only once
 * a second person confirmed the alarm (a prank never reaches a mother), or at once when the person
 * raised it for themselves (nobody pranks their own contact), to the emergency contact of
 * the person in danger, the organiser's (the centre manager's on a stay) and the trip's base contact.
 * The solved message goes to the same people, and only if they were told of the danger.
 */
final class ApplyAlarm
{
    public function __construct(
        private readonly SafetyMessenger $messenger,
        private readonly UpdateComposer $composer,
        private readonly Contacts $contacts,
    ) {}

    public function __invoke(SafetyNetwork $network): void
    {
        $events = SafetyEvent::query()->where('network_id', $network->id)->get()->map(fn (SafetyEvent $e) => $e->decoded())->all();
        $userOf = SafetyMember::query()->where('network_id', $network->id)->pluck('user_id', 'member_index');
        $state = null;

        foreach (AlarmProjection::project($events) as $alarm) {
            $target = $userOf[$alarm['target']] ?? null;
            $self = $alarm['raisedBy'] === $alarm['target'];
            if ($target === null || ($alarm['confirmedBy'] === null && ! $self)) {
                continue; // nobody outside hears of an alarm one person raised for someone else
            }
            // A late raise can become the alarm's name: notices given under any of its names count.
            $names = [$alarm['id'], ...$alarm['aliases']];
            $toldDanger = $this->noticed($names, 'danger');
            if (! $toldDanger && $alarm['solvedAt'] === null && $this->claim($alarm['id'], 'danger')) {
                $state ??= NetworkState::load($network, CarbonImmutable::now());
                foreach ($this->recipients($network, $target) as [$phone, $template]) {
                    $template = $self ? ($template === 'danger' ? 'danger_self' : 'danger_self_organiser') : $template;
                    $template = $network->kind === 'outing' ? $template.'_outing' : $template;
                    $locale = SafetyRecipient::localeOf($phone);
                    $m = $this->composer->danger($state, $template, $target, (string) ($userOf[$alarm['raisedBy']] ?? ''), (string) ($userOf[$alarm['confirmedBy']] ?? ''), CarbonImmutable::createFromTimestamp($alarm['raisedAt']), $locale);
                    $this->messenger->send($phone, $m['template'], $locale, $m['params'], $network->id, $target);
                }

                continue;
            }
            if ($toldDanger && $alarm['solvedAt'] !== null && ! $this->noticed($names, 'solved') && $this->claim($alarm['id'], 'solved')) {
                $state ??= NetworkState::load($network, CarbonImmutable::now());
                foreach ($this->recipients($network, $target) as [$phone]) {
                    $locale = SafetyRecipient::localeOf($phone);
                    $m = $this->composer->solved($state, $network->kind === 'outing' ? 'solved_outing' : 'solved', $target, (string) ($userOf[$alarm['solvedBy']] ?? ''), CarbonImmutable::createFromTimestamp($alarm['solvedAt']), $alarm['note'], $locale);
                    $this->messenger->send($phone, $m['template'], $locale, $m['params'], $network->id, $target);
                }
            }
        }
    }

    /** @return list<array{0: string, 1: 'danger'|'danger_organiser'}> one entry per phone number */
    private function recipients(SafetyNetwork $network, string $targetId): array
    {
        $out = [];
        $add = function (?string $phone, string $template) use (&$out) {
            if ($phone !== null && ! isset($out[$phone])) {
                $out[$phone] = [$phone, $template];
            }
        };
        $add($this->contacts->emergencyForAlarm($targetId)?->phone, 'danger');
        if ($network->organiser_id !== null && $network->organiser_id !== $targetId) {
            $add($this->contacts->emergencyForAlarm($network->organiser_id)?->phone, 'danger_organiser');
        }
        if ($network->kind === 'trip') {
            $add($this->contacts->tripContactForAlarm($network->subject_id)?->phone, 'danger');
        }

        return array_values($out);
    }

    /** @param  list<string>  $alarmIds  the alarm's names */
    private function noticed(array $alarmIds, string $kind): bool
    {
        return DB::table('safety_alarm_notices')->whereIn('alarm_id', $alarmIds)->where('kind', $kind)->exists();
    }

    /** Takes the notice; false when another upload took it first. */
    private function claim(string $alarmId, string $kind): bool
    {
        try {
            DB::table('safety_alarm_notices')->insert(['alarm_id' => $alarmId, 'kind' => $kind, 'sent_at' => now()]);

            return true;
        } catch (QueryException) {
            return false;
        }
    }
}
