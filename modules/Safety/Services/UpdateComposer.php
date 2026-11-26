<?php

namespace Modules\Safety\Services;

use Carbon\CarbonImmutable;

/**
 * Turns a network's state into the WhatsApp texts. Facts only, same order every time: when last
 * heard and through whom, battery and signal, where, the group, who to call, when it ends.
 * Never an adjective about the facts: "2 h 10 min ago" is all it says about a long silence.
 */
final class UpdateComposer
{
    private const TZ = 'Africa/Tunis';

    /** Between members' lines in one parameter. */
    private const JOIN = ' · ';

    /** Closer than this to the trip's place reads as "at the camp spot". */
    private const AT_PLACE_METRES = 150;

    /** A position older than this says when it was taken. */
    private const OLD_POSITION_MINUTES = 30;

    /** Silences longer than this also say the clock time. */
    private const SAY_TIME_AFTER_MINUTES = 60;

    /** @return array{template: 'update', params: array<string, string>} */
    public function forMember(NetworkState $s, string $userId, string $locale): array
    {
        $m = $s->member($userId);
        $name = $m['firstName'] ?? '';

        return ['template' => 'update', 'params' => [
            'name' => $name,
            'trip' => $s->title($locale),
            'heard' => $this->heard($s, $m, $locale),
            'status' => $this->status($m, $locale),
            'position' => $this->position($s, $m, $locale),
            'group' => $this->group($s, $locale),
            'reachable' => $this->reachable($s, $userId, $locale),
            'ends' => $this->t($s->isStay() ? 'stay_ends' : 'trip_ends', $locale, ['when' => $this->when($s->endsAt(), $locale)]),
        ]];
    }

    /** The trip contact's summary of the whole group. @return array{template: 'group_update', params: array<string, string>} */
    public function forGroup(NetworkState $s, string $locale): array
    {
        $hourAgo = $s->now->subHour();
        $quiet = [];
        $organiserLine = '';
        foreach ($s->members() as $member) {
            $m = $s->member($member['userId']);
            if ($member['userId'] === $s->network->organiser_id) {
                $organiserLine = $m['heardAt'] === null
                    ? $this->t('organiser_not_heard', $locale, ['name' => $m['firstName']])
                    : $this->t('organiser_heard', $locale, ['name' => $m['firstName'], 'ago' => $this->ago($m['heardAt'], $s->now, $locale)]);

                continue;
            }
            if ($m['heardAt'] === null || $m['heardAt']->lt($hourAgo)) {
                $quiet[] = $m['heardAt'] === null
                    ? $this->t('quiet_never', $locale, ['name' => $m['firstName']])
                    : $this->t('quiet_person', $locale, ['name' => $m['firstName'], 'ago' => $this->ago($m['heardAt'], $s->now, $locale)]);
            }
        }

        return ['template' => 'group_update', 'params' => [
            'trip' => $s->title($locale),
            'organiser' => $s->organiserName($locale),
            'group' => $this->t('group', $locale, ['heard' => (string) $s->heardWithin(60), 'total' => (string) $s->size()]),
            'quiet' => $quiet === [] ? $this->t('quiet_none', $locale) : $this->t('quiet', $locale, ['people' => implode(', ', $quiet)]),
            'organiser_heard' => $organiserLine,
        ]];
    }

    /**
     * When a contact's members arrive (or an hour after the start): a line each, arrived or on the
     * way, and how to ask for more. One parameter per list: Meta refuses newlines in parameters.
     *
     * @param  list<string>  $userIds
     * @return array{template: 'arrived', params: array<string, string>}
     */
    public function arrival(NetworkState $s, array $userIds, string $locale): array
    {
        $lines = array_map(function (string $id) use ($s, $locale) {
            $m = $s->member($id);
            $at = $s->arrivedAt($id);

            return $at !== null
                ? $this->t('arrived_line', $locale, ['name' => $m['firstName'] ?? '', 'time' => $at->setTimezone(self::TZ)->format('H:i')])
                : $this->t('on_the_way_line', $locale, ['name' => $m['firstName'] ?? '', 'heard' => $this->heard($s, $m, $locale)]);
        }, $userIds);

        return ['template' => 'arrived', 'params' => [
            'trip' => $s->title($locale),
            'lines' => implode(self::JOIN, $lines),
            'reachable' => $this->reachable($s, $userIds, $locale),
        ]];
    }

    /**
     * The 21:00 message: the hourly facts for each of the contact's members, in one message.
     *
     * @param  list<string>  $userIds
     * @return array{template: 'evening', params: array<string, string>}
     */
    public function evening(NetworkState $s, array $userIds, string $locale): array
    {
        $lines = array_map(function (string $id) use ($s, $locale) {
            $m = $s->member($id);

            return $this->t('evening_line', $locale, [
                'name' => $m['firstName'] ?? '',
                'heard' => $this->heard($s, $m, $locale),
                'status' => $this->status($m, $locale),
                'position' => $this->position($s, $m, $locale),
            ]);
        }, $userIds);

        return ['template' => 'evening', 'params' => [
            'trip' => $s->title($locale),
            'lines' => implode(self::JOIN, $lines),
            'group' => $this->group($s, $locale),
            'reachable' => $this->reachable($s, $userIds, $locale),
            'ends' => $this->t($s->isStay() ? 'stay_ends' : 'trip_ends', $locale, ['when' => $this->when($s->endsAt(), $locale)]),
        ]];
    }

    /** The trip contact's arrival message: how many of the campers have arrived. @return array{template: 'group_arrived', params: array<string, string>} */
    public function groupArrival(NetworkState $s, string $locale): array
    {
        $campers = array_values(array_filter($s->members(), fn ($m) => $m['userId'] !== $s->network->organiser_id));
        $arrived = count(array_filter($campers, fn ($m) => $s->arrivedAt($m['userId']) !== null));

        return ['template' => 'group_arrived', 'params' => [
            'trip' => $s->title($locale),
            'organiser' => $s->organiserName($locale),
            'group' => $this->t('arrived_count', $locale, ['arrived' => (string) $arrived, 'total' => (string) count($campers)]),
        ]];
    }

    /** The trip contact's 21:00 summary: the old hourly group summary. @return array{template: 'group_evening', params: array<string, string>} */
    public function groupEvening(NetworkState $s, string $locale): array
    {
        return ['template' => 'group_evening', 'params' => $this->forGroup($s, $locale)['params']];
    }

    /** After an "update" ask, when a newer status landed. @return array{template: 'fresh_update', params: array<string, string>} */
    public function fresh(NetworkState $s, string $userId, string $locale): array
    {
        $m = $s->member($userId);

        return ['template' => 'fresh_update', 'params' => [
            'name' => $m['firstName'] ?? '',
            'heard' => $this->heard($s, $m, $locale),
            'status' => $this->status($m, $locale),
            'reachable' => $this->reachable($s, $userId, $locale),
        ]];
    }

    /**
     * A danger alarm, once a second person confirmed it (or at once, raised for yourself: the
     * `_self` templates, with no raiser or confirmer): who, when, where, who to call. The
     * organiser's contact gets the same facts, worded about the trip they lead.
     *
     * @param  'danger'|'danger_organiser'|'danger_self'|'danger_self_organiser'|'danger_outing'|'danger_self_outing'  $template
     * @return array{template: string, params: array<string, string>}
     */
    public function danger(NetworkState $s, string $template, string $targetId, string $raiserId, string $confirmerId, CarbonImmutable $raisedAt, string $locale): array
    {
        return ['template' => $template, 'params' => [
            'name' => $s->member($targetId)['firstName'] ?? '',
            'raiser' => $s->member($raiserId)['firstName'] ?? '',
            'confirmer' => $s->member($confirmerId)['firstName'] ?? '',
            'time' => $raisedAt->setTimezone(self::TZ)->format('H:i'),
            'trip' => $s->title($locale),
            'outing' => $s->title($locale),
            'organiser' => $s->organiserName($locale),
            'position' => $this->position($s, $s->member($targetId), $locale),
            'reachable' => $this->reachable($s, $targetId, $locale),
        ]];
    }

    /**
     * The alarm is over, with the line written when solving it.
     *
     * @param  'solved'|'solved_outing'  $template
     * @return array{template: string, params: array<string, string>}
     */
    public function solved(NetworkState $s, string $template, string $targetId, string $solverId, CarbonImmutable $solvedAt, ?string $note, string $locale): array
    {
        return ['template' => $template, 'params' => [
            'name' => $s->member($targetId)['firstName'] ?? '',
            'outing' => $s->title($locale),
            'solver' => $s->member($solverId)['firstName'] ?? '',
            'time' => $solvedAt->setTimezone(self::TZ)->format('H:i'),
            'note' => $note === null || trim($note) === '' ? '' : $this->t('solved_note', $locale, ['note' => trim($note)]),
            'reachable' => $this->reachable($s, $targetId, $locale),
        ]];
    }

    /** @param  array<string, mixed>|null  $m */
    private function heard(NetworkState $s, ?array $m, string $locale): string
    {
        if ($m === null || $m['heardAt'] === null) {
            return $this->t('not_heard', $locale, ['name' => $m['firstName'] ?? '']);
        }
        $via = $m['viaSelf'] || $m['viaFirstName'] === null
            ? $this->t('via_self', $locale, ['name' => $m['firstName']])
            : $this->t('via_other', $locale, ['name' => $m['viaFirstName']]);
        $long = $m['heardAt']->diffInMinutes($s->now) > self::SAY_TIME_AFTER_MINUTES;

        return $this->t($long ? 'heard_long' : 'heard', $locale, [
            'ago' => $this->ago($m['heardAt'], $s->now, $locale),
            'time' => $m['heardAt']->setTimezone(self::TZ)->format('H:i'),
            'via' => $via,
        ]);
    }

    /** @param  array<string, mixed>|null  $m */
    private function status(?array $m, string $locale): string
    {
        if ($m === null || $m['heardAt'] === null) {
            return $this->t('no_status', $locale);
        }
        $signal = $this->t($m['hasData'] ? 'signal_yes' : 'signal_no', $locale);

        return $m['battery'] === null ? $signal : $this->t('status', $locale, ['battery' => $m['battery'].'%', 'signal' => $signal]);
    }

    /** @param  array<string, mixed>|null  $m */
    private function position(NetworkState $s, ?array $m, string $locale): string
    {
        if ($m === null || $m['position'] === null) {
            return $this->t('no_position', $locale);
        }
        $link = sprintf('https://maps.google.com/?q=%.4f,%.4f', $m['position']['lat'], $m['position']['lng']);
        if ($m['distanceM'] === null) {
            return $this->t('position_no_place', $locale, ['link' => $link]);
        }
        $at = $m['distanceM'] < self::AT_PLACE_METRES;
        $where = $s->isStay()
            ? ($at ? $this->t('at_centre', $locale) : $this->t('from_centre', $locale, ['km' => $this->km($m['distanceM'])]))
            : ($at ? $this->t('at_camp', $locale) : $this->t('from_camp', $locale, ['km' => $this->km($m['distanceM'])]));

        // Never let an old fix read like a fresh one under "last heard 2 min ago".
        $at = $m['positionAt'] ?? null;
        if ($at !== null && $at->diffInMinutes($s->now) > self::OLD_POSITION_MINUTES) {
            return $this->t('position_old', $locale, ['time' => $at->setTimezone(self::TZ)->format('H:i'), 'link' => $link, 'where' => $where]);
        }

        return $this->t('position', $locale, ['link' => $link, 'where' => $where]);
    }

    private function group(NetworkState $s, string $locale): string
    {
        $lastData = $s->lastDataAt();
        if ($lastData === null || $lastData->lt($s->now->subMinutes(NetworkState::REACHABLE_MINUTES))) {
            return $lastData === null
                ? $this->t('nobody_signal_ever', $locale)
                : $this->t('nobody_signal', $locale, ['time' => $lastData->setTimezone(self::TZ)->format('H:i')]);
        }

        return $this->t('group', $locale, ['heard' => (string) $s->heardWithin(60), 'total' => (string) $s->size()]);
    }

    /** @param  string|list<string>  $userIds  the members the message is about, never listed */
    private function reachable(NetworkState $s, string|array $userIds, string $locale): string
    {
        $people = $s->reachable($userIds);
        $anyReachable = collect($people)->contains('reachable', true);
        $lines = array_map(function (array $p) use ($s, $locale) {
            $key = ! $p['organiser'] ? 'person' : ($s->isStay() ? 'centre_tag' : 'organiser_tag');
            $person = $this->t($key, $locale, ['name' => $p['organiser'] ? $s->organiserName($locale) : $p['firstName'], 'phone' => $p['phone']]);

            return $p['reachable'] ? $person : $this->t('maybe_out', $locale, ['person' => $person]);
        }, $people);

        return $lines === [] ? $this->t('nobody_to_call', $locale) : $this->t($anyReachable ? 'reachable' : 'to_call', $locale, ['people' => implode(' · ', $lines)]);
    }

    private function ago(CarbonImmutable $at, CarbonImmutable $now, string $locale): string
    {
        $minutes = max(0, (int) floor($at->diffInMinutes($now)));
        if ($minutes < 60) {
            return $this->t('ago_min', $locale, ['m' => (string) $minutes]);
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $m === 0 ? $this->t('ago_hours_only', $locale, ['h' => (string) $h]) : $this->t('ago_hours', $locale, ['h' => (string) $h, 'm' => (string) $m]);
    }

    private function when(CarbonImmutable $at, string $locale): string
    {
        return $at->setTimezone(self::TZ)->locale($locale)->isoFormat('dddd HH:mm');
    }

    private function km(int $metres): string
    {
        return number_format($metres / 1000, 1, '.', '');
    }

    /** @param  array<string, string>  $params */
    private function t(string $key, string $locale, array $params = []): string
    {
        return __("safety::safety.{$key}", $params, $locale);
    }
}
