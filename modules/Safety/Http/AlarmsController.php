<?php

namespace Modules\Safety\Http;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Safety\Models\SafetyEvent;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Support\AlarmProjection;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class AlarmsController
{
    /** GET /safety/{id}/alarms: the organiser's (or centre manager's) log of the network's alarms, newest first. */
    public function index(Request $request, string $id): JsonResponse
    {
        $network = SafetyNetwork::query()->find($id);
        if ($network === null || $network->organiser_id !== (string) $request->user()?->getAuthIdentifier()) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser sees the alarm log');
        }
        $events = SafetyEvent::query()->where('network_id', $network->id)->get();
        $uploaders = $events->pluck('uploaded_by', 'id');
        $indexOf = SafetyMember::query()->where('network_id', $network->id)->pluck('member_index', 'user_id');
        $notices = DB::table('safety_alarm_notices')->whereIn('alarm_id', $events->pluck('id'))->get()->groupBy('alarm_id');
        $iso = fn (?int $t) => $t === null ? null : CarbonImmutable::createFromTimestamp($t)->toIso8601String();
        $told = fn (string $alarmId, string $kind) => ($n = $notices->get($alarmId)?->firstWhere('kind', $kind)) === null
            ? null : CarbonImmutable::parse($n->sent_at)->toIso8601String();

        $data = collect(AlarmProjection::project($events->map(fn (SafetyEvent $e) => $e->decoded())->all()))
            ->sortByDesc('raisedAt')->values()
            ->map(fn (array $a) => [
                ...$a,
                'raisedAt' => $iso($a['raisedAt']),
                'confirmedAt' => $iso($a['confirmedAt']),
                'solvedAt' => $iso($a['solvedAt']),
                'requests' => array_map(fn (array $r) => [...$r, 'at' => $iso($r['at'])], $a['requests']),
                'contactsToldAt' => $told($a['id'], 'danger'),
                'solvedToldAt' => $told($a['id'], 'solved'),
                'firstUploadedBy' => ($i = $indexOf[$uploaders[$a['id']] ?? ''] ?? null) === null ? null : ['index' => $i],
            ])->all();

        return response()->json(['data' => $data, 'serverTime' => now()->toIso8601String()]);
    }
}
