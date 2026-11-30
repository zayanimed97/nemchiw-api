<?php

namespace Modules\Safety\Support;

/**
 * Alarm events → the alarms they describe. The app applies the same rules
 * (`src/features/danger/alarm.ts`); both are tested against tests/fixtures/alarm-cases.json.
 *
 * Events apply in (time, id) order, each id once. A raise for someone with an open alarm counts as
 * that alarm's confirmation when it comes from another person (two people pressing at once, out of
 * range of each other), and is ignored otherwise. Confirmations from the raiser are ignored; only
 * the first counts. Requests, takes and the solve apply to open alarms only; a solved alarm takes
 * nothing more. A raise folded into an open alarm stays one of its names (`aliases`): events
 * pointing at it reach the alarm.
 */
final class AlarmProjection
{
    public const RAISED = 1;

    public const CONFIRMED = 2;

    public const REQUEST = 3;

    public const TAKE = 4;

    public const UNTAKE = 5;

    public const SOLVED = 6;

    /**
     * @param  list<array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string}>  $events
     * @return list<array{id: string, aliases: list<string>, target: int, raisedBy: int, raisedAt: int, confirmedBy: ?int, confirmedAt: ?int, requests: list<array{id: string, author: int, text: ?string, at: int, takers: list<int>}>, solvedBy: ?int, solvedAt: ?int, note: ?string}>
     */
    public static function project(array $events): array
    {
        usort($events, fn ($a, $b) => [$a['at'], $a['id']] <=> [$b['at'], $b['id']]);
        $seen = [];
        $alarms = [];       // id => state, in creation order
        $openFor = [];      // target => alarm id
        $requestAlarm = []; // request id => alarm id
        $aliasOf = [];      // folded raise id => alarm id

        foreach ($events as $e) {
            if (isset($seen[$e['id']])) {
                continue;
            }
            $seen[$e['id']] = true;

            if ($e['kind'] === self::RAISED) {
                $open = $openFor[$e['target']] ?? null;
                if ($open === null) {
                    $alarms[$e['id']] = [
                        'id' => $e['id'], 'aliases' => [], 'target' => $e['target'], 'raisedBy' => $e['author'], 'raisedAt' => $e['at'],
                        'confirmedBy' => null, 'confirmedAt' => null, 'requests' => [],
                        'solvedBy' => null, 'solvedAt' => null, 'note' => null,
                    ];
                    $openFor[$e['target']] = $e['id'];
                } else {
                    $alarms[$open]['aliases'][] = $e['id'];
                    $aliasOf[$e['id']] = $open;
                    self::confirm($alarms[$open], $e);
                }

                continue;
            }

            $alarmId = in_array($e['kind'], [self::TAKE, self::UNTAKE], true) ? ($requestAlarm[$e['ref']] ?? null) : ($aliasOf[$e['ref']] ?? $e['ref']);
            if ($alarmId === null || ! isset($alarms[$alarmId]) || $alarms[$alarmId]['solvedAt'] !== null) {
                continue;
            }
            $alarm = &$alarms[$alarmId];
            switch ($e['kind']) {
                case self::CONFIRMED:
                    self::confirm($alarm, $e);
                    break;
                case self::REQUEST:
                    $alarm['requests'][] = ['id' => $e['id'], 'author' => $e['author'], 'text' => $e['text'], 'at' => $e['at'], 'takers' => []];
                    $requestAlarm[$e['id']] = $alarmId;
                    break;
                case self::TAKE:
                case self::UNTAKE:
                    foreach ($alarm['requests'] as &$request) {
                        if ($request['id'] !== $e['ref']) {
                            continue;
                        }
                        $takers = array_values(array_diff($request['takers'], [$e['author']]));
                        if ($e['kind'] === self::TAKE) {
                            $takers[] = $e['author'];
                        }
                        sort($takers);
                        $request['takers'] = $takers;
                    }
                    unset($request);
                    break;
                case self::SOLVED:
                    $alarm['solvedBy'] = $e['author'];
                    $alarm['solvedAt'] = $e['at'];
                    $alarm['note'] = $e['text'];
                    unset($openFor[$alarm['target']]);
                    break;
            }
            unset($alarm);
        }

        return array_values($alarms);
    }

    /** @param  array<string, mixed>  $alarm */
    private static function confirm(array &$alarm, array $e): void
    {
        if ($alarm['confirmedBy'] === null && $e['author'] !== $alarm['raisedBy']) {
            $alarm['confirmedBy'] = $e['author'];
            $alarm['confirmedAt'] = $e['at'];
        }
    }
}
