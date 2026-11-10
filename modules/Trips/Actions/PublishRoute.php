<?php

namespace Modules\Trips\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Support\RouteGeometry;
use Modules\Trips\Support\TripKind;

/**
 * A route recorded on the phone, for every date of a series. The phone simplified it and placed
 * the meeting points (so the preview works offline); the server checks the shape and the
 * meeting-point rule, recomputes length and climb, and makes it live (certified organiser) or
 * puts it in the admin's queue (community host).
 */
final class PublishRoute
{
    public function __construct(private readonly OrganiserRecords $records) {}

    /** @param array{points: list<array>, meetingPoints: list<array<string, mixed>>, recordedAt: string} $data */
    public function __invoke(TripSeries $series, string $actorId, array $data): TripRoute
    {
        if ($series->organiser_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can record this route');
        }
        if (! in_array($series->kind, [TripKind::HIKE_PRO, TripKind::HIKE_COMMUNITY], true)) {
            throw new ApiException(ApiErrorCode::RouteNotHike, 'Routes are for hikes');
        }
        $points = array_map(fn (array $p) => [(float) $p[0], (float) $p[1], isset($p[2]) ? (float) $p[2] : null], $data['points']);
        $this->check($points, $data['meetingPoints']);

        return DB::transaction(function () use ($series, $actorId, $data, $points) {
            // A newer recording supersedes any still waiting for the admin, so an older one can't be approved over it.
            TripRoute::query()->where('series_id', $series->id)->where('status', TripRoute::PENDING)
                ->update(['status' => TripRoute::REPLACED]);
            $route = TripRoute::query()->create([
                'series_id' => $series->id,
                'organiser_id' => $actorId,
                'status' => TripRoute::PENDING,
                'points' => $points,
                'meeting_points' => array_values($data['meetingPoints']),
                'length_m' => (int) round(RouteGeometry::length($points)),
                'climb_m' => (int) round(RouteGeometry::climb($points)),
                'recorded_at' => CarbonImmutable::parse($data['recordedAt'])->utc(),
            ]);
            if ($this->records->isCertified($actorId)) {
                self::goLive($route);
            }

            return $route->fresh();
        });
    }

    /** The route becomes the series' live one; the previous live route retires. */
    public static function goLive(TripRoute $route, ?string $adminId = null): void
    {
        TripRoute::query()->where('series_id', $route->series_id)->where('status', TripRoute::LIVE)
            ->where('id', '!=', $route->id)->update(['status' => TripRoute::REPLACED]);
        $route->forceFill(['status' => TripRoute::LIVE, 'reviewed_by' => $adminId ?? $route->reviewed_by])->save();
    }

    /** @param list<array> $points @param list<array<string, mixed>> $meetingPoints */
    private function check(array $points, array $meetingPoints): void
    {
        $limits = config('trips.routes');
        $fail = fn (string $why) => throw new ApiException(ApiErrorCode::RouteInvalid, $why);
        if (count($points) < 2 || count($points) > $limits['max_points']) {
            $fail('A route has between 2 and '.$limits['max_points'].' points');
        }
        for ($i = 1; $i < count($points); $i++) {
            if (RouteGeometry::distance($points[$i - 1], $points[$i]) > $limits['max_jump_m']) {
                $fail('The route jumps more than '.$limits['max_jump_m'].' m between two points');
            }
        }
        $along = [];
        foreach ($meetingPoints as $mp) {
            $at = RouteGeometry::project($points, [(float) $mp['lng'], (float) $mp['lat']]);
            if ($at['offset'] > $limits['on_line_m']) {
                $fail('A meeting point is off the route');
            }
            $along[] = $at['along'];
        }
        sort($along);
        if ($along === [] || $along[0] > $limits['on_line_m']) {
            $fail('The trailhead must be a meeting point');
        }
        $stops = [...$along, RouteGeometry::length($points)];
        for ($i = 1; $i < count($stops); $i++) {
            if ($limits['max_gap_m'] < $stops[$i] - $stops[$i - 1]) {
                $fail('No stretch of the route may go without a meeting point for more than 500 m');
            }
        }
    }
}
