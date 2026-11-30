<?php

namespace Modules\Trips\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\HikeMoved;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Support\TripKind;
use Modules\Trips\Support\TripStatus;

/**
 * The hikes of a trip date and of its series. At most one a Tunis day, inside the trip; a hike
 * trip has exactly one, at the trip's own times. Once someone is accepted on a date its hikes
 * can't be removed and a set difficulty can't change; times can move (weather) and hikes can be added.
 *
 * Entries arrive as the app sends them: {seriesHikeId?, day, startsTime?, endsTime?, difficulty, distanceM?, climbM?}.
 */
final class SaveHikes
{
    private const TZ = TripHike::TZ;

    /**
     * One date's hikes. `$entries` null keeps the current list (or, for a new date, copies the
     * series'), re-placed on the trip's dates: used when only the dates or the kind changed.
     *
     * @param  list<array<string, mixed>>|null  $entries
     */
    public function forDate(Trip $trip, ?array $entries, bool $isNew): void
    {
        $series = TripSeries::query()->findOrFail($trip->series_id);
        $current = $trip->hikes()->get();
        if ($entries === null && ! $isNew && $trip->kind !== TripKind::CAMPING) {
            // A hike trip (perhaps a camping trip until now) keeps one hike: its first, or a new one.
            $first = $current->first();
            $entries = [$first === null ? ['day' => 1, 'difficulty' => null, 'implicit' => true]
                : ['seriesHikeId' => $first->series_hike_id, 'day' => 1, 'difficulty' => $first->difficulty, 'implicit' => true, 'replaced' => true]];
        }
        $entries ??= $isNew ? $this->fromTemplate($series, $trip) : $this->fromCurrent($current);
        $entries = $this->normalise($trip, $entries, $current);
        $locked = ! $isNew && $trip->hasAccepted();

        $kept = [];
        foreach ($entries as $i => $entry) {
            $existing = $current->first(fn (TripHike $h) => $entry['seriesHikeId'] !== null
                ? $h->series_hike_id === $entry['seriesHikeId'] : $h->day === $entry['day']);
            if ($existing === null && $entry['difficulty'] === null && ! $entry['implicit']) {
                throw ValidationException::withMessages(["hikes.{$i}.difficulty" => 'How hard is this hike?']);
            }
            if ($existing !== null && $locked && $existing->difficulty !== null && $entry['difficulty'] !== $existing->difficulty) {
                throw new ApiException(ApiErrorCode::HikesLocked, 'The difficulty is fixed once someone is accepted', details: ['day' => $entry['day']]);
            }
            $template = $this->template($series, $entry, $existing);
            $moved = $existing !== null && (! $existing->starts_at->equalTo($entry['startsAt']) || ! $existing->ends_at->equalTo($entry['endsAt']));
            $hike = $existing ?? new TripHike(['trip_id' => $trip->id]);
            $hike->fill([
                'series_hike_id' => $template->id, 'day' => $entry['day'],
                'starts_at' => $entry['startsAt'], 'ends_at' => $entry['endsAt'],
                'difficulty' => $entry['difficulty'], 'distance_m' => $entry['distanceM'], 'climb_m' => $entry['climbM'],
            ]);
            if ($moved && $entry['byHand']) {
                $hike->times_edited = true;
            }
            if ($moved) {
                $hike->woken_at = null; // a later start wakes the phones again
            }
            $hike->save();
            $kept[] = $hike->id;
            if ($moved && $trip->status === TripStatus::PUBLISHED) {
                event(new HikeMoved($trip->id, $trip->organiser_id, $entry['day'], $entry['startsAt']->toIso8601String()));
            }
        }
        $removed = $current->reject(fn (TripHike $h) => in_array($h->id, $kept, true));
        if ($removed->isNotEmpty() && $locked) {
            throw new ApiException(ApiErrorCode::HikesLocked, 'Hikes stay once someone is accepted', details: ['day' => $removed->first()->day]);
        }
        foreach ($removed as $hike) {
            $hike->delete();
            $this->dropIfUnused($hike->series_hike_id);
        }
    }

    /**
     * The series' hikes, then every follower date (future, nobody accepted) the same way, keeping
     * a date's hand-edited times.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  Collection<int, Trip>  $followers
     */
    public function forSeries(TripSeries $series, array $entries, Collection $followers): void
    {
        foreach ($entries as $i => $entry) {
            if (! isset($entry['seriesHikeId']) && ($entry['difficulty'] ?? null) === null) {
                throw ValidationException::withMessages(["hikes.{$i}.difficulty" => 'How hard is this hike?']);
            }
        }
        $days = array_column($entries, 'day');
        if (count($days) !== count(array_unique($days))) {
            throw ValidationException::withMessages(['hikes' => 'One hike a day at most']);
        }
        $keep = [];
        foreach ($entries as $entry) {
            $template = isset($entry['seriesHikeId'])
                ? SeriesHike::query()->where('series_id', $series->id)->findOrFail($entry['seriesHikeId'])
                : SeriesHike::query()->firstOrNew(['series_id' => $series->id, 'day' => $entry['day']]);
            $template->fill([
                'day' => $entry['day'],
                'starts_time' => $entry['startsTime'] ?? $template->starts_time,
                'ends_time' => $entry['endsTime'] ?? $template->ends_time,
                'difficulty' => $entry['difficulty'] ?? $template->difficulty,
                'distance_m' => $entry['distanceM'] ?? null,
                'climb_m' => $entry['climbM'] ?? null,
            ]);
            if ($template->starts_time === null || $template->ends_time === null) {
                throw ValidationException::withMessages(['hikes' => 'When does this hike start and end?']);
            }
            $template->save();
            $keep[] = $template->id;
        }
        foreach ($followers as $trip) {
            $current = $trip->hikes()->get();
            $dated = [];
            foreach (SeriesHike::query()->whereIn('id', $keep)->orderBy('day')->get() as $template) {
                $own = $current->first(fn (TripHike $h) => $h->series_hike_id === $template->id);
                $times = $own !== null && $own->times_edited
                    ? ['startsTime' => $this->local($own->starts_at), 'endsTime' => $this->local($own->ends_at)]
                    : ['startsTime' => $template->starts_time, 'endsTime' => $template->ends_time];
                if ($template->day > $this->dayCount($trip)) {
                    continue; // this date is shorter than the series: the hike isn't on it
                }
                $dated[] = ['seriesHikeId' => $template->id, 'day' => $template->day, 'difficulty' => $template->difficulty,
                    'distanceM' => $template->distance_m, 'climbM' => $template->climb_m, 'fromSeries' => true] + $times;
            }
            $this->forDate($trip, $dated, false);
        }
        SeriesHike::query()->where('series_id', $series->id)->whereNotIn('id', $keep)->pluck('id')
            ->each(fn (string $id) => $this->dropIfUnused($id));
    }

    /** Tunis days the trip covers: Fri 17:00 to Sun 12:00 is 3. */
    public function dayCount(Trip $trip): int
    {
        $from = CarbonImmutable::instance($trip->starts_at)->setTimezone(self::TZ)->startOfDay();
        $to = CarbonImmutable::instance($trip->ends_at)->setTimezone(self::TZ)->startOfDay();

        return (int) $from->diffInDays($to) + 1;
    }

    /**
     * Checks the list against the trip and turns times into timestamps on this date.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  Collection<int, TripHike>  $current
     * @return list<array<string, mixed>>
     */
    private function normalise(Trip $trip, array $entries, Collection $current): array
    {
        $hikeTrip = $trip->kind !== TripKind::CAMPING;
        if ($hikeTrip && count($entries) !== 1) {
            throw ValidationException::withMessages(['hikes' => 'A hike trip is one hike']);
        }
        $days = array_column($entries, 'day');
        if (count($days) !== count(array_unique($days))) {
            throw ValidationException::withMessages(['hikes' => 'One hike a day at most']);
        }
        $dayOne = CarbonImmutable::instance($trip->starts_at)->setTimezone(self::TZ)->startOfDay();
        $out = [];
        foreach (array_values($entries) as $i => $entry) {
            $day = $hikeTrip ? 1 : (int) $entry['day'];
            if ($hikeTrip) {
                [$starts, $ends] = [CarbonImmutable::instance($trip->starts_at), CarbonImmutable::instance($trip->ends_at)];
            } else {
                if (! isset($entry['startsTime'], $entry['endsTime'])) {
                    throw ValidationException::withMessages(["hikes.{$i}.startsTime" => 'When does this hike start and end?']);
                }
                $date = $dayOne->addDays($day - 1)->toDateString();
                $starts = CarbonImmutable::parse("{$date} {$entry['startsTime']}", self::TZ)->utc();
                $ends = CarbonImmutable::parse("{$date} {$entry['endsTime']}", self::TZ)->utc();
                if ($ends->lessThanOrEqualTo($starts)) {
                    throw ValidationException::withMessages(["hikes.{$i}.endsTime" => 'A hike ends after it starts']);
                }
                if ($day < 1 || $starts->lessThan($trip->starts_at) || $ends->greaterThan($trip->ends_at)) {
                    throw new ApiException(ApiErrorCode::HikeOutsideTrip, 'This hike is outside the trip', details: ['day' => $day]);
                }
            }
            $existing = $current->first(fn (TripHike $h) => isset($entry['seriesHikeId']) ? $h->series_hike_id === $entry['seriesHikeId'] : $h->day === $day);
            $out[] = [
                'seriesHikeId' => $entry['seriesHikeId'] ?? null, 'day' => $day, 'startsAt' => $starts, 'endsAt' => $ends,
                // A migrated hike keeps no difficulty until its organiser sets one.
                'difficulty' => array_key_exists('difficulty', $entry) ? $entry['difficulty'] : $existing?->difficulty,
                'distanceM' => array_key_exists('distanceM', $entry) ? $entry['distanceM'] : $existing?->distance_m,
                'climbM' => array_key_exists('climbM', $entry) ? $entry['climbM'] : $existing?->climb_m,
                'implicit' => (bool) ($entry['implicit'] ?? false),
                'byHand' => ! ($entry['fromSeries'] ?? false) && ! ($entry['replaced'] ?? false) && ! $hikeTrip,
                'startsTime' => $this->local($starts), 'endsTime' => $this->local($ends),
            ];
        }

        return $out;
    }

    /** A new date of a series: the series' hikes that fall within it. */
    private function fromTemplate(TripSeries $series, Trip $trip): array
    {
        $templates = $series->hikes()->get();
        if ($templates->isEmpty() && $trip->kind !== TripKind::CAMPING) {
            // A hike trip always has its one hike; sent without, it waits for a difficulty.
            return [['day' => 1, 'difficulty' => null, 'implicit' => true]];
        }

        return $templates->filter(fn (SeriesHike $h) => $h->day <= $this->dayCount($trip))
            ->map(fn (SeriesHike $h) => ['seriesHikeId' => $h->id, 'day' => $h->day, 'startsTime' => $h->starts_time,
                'endsTime' => $h->ends_time, 'difficulty' => $h->difficulty, 'distanceM' => $h->distance_m,
                'climbM' => $h->climb_m, 'fromSeries' => true, 'implicit' => true])
            ->values()->all();
    }

    /** The date's own hikes, placed again on its (possibly moved) dates at the same local times. */
    private function fromCurrent(Collection $current): array
    {
        return $current->map(fn (TripHike $h) => ['seriesHikeId' => $h->series_hike_id, 'day' => $h->day,
            'startsTime' => $this->local($h->starts_at), 'endsTime' => $this->local($h->ends_at),
            'difficulty' => $h->difficulty, 'distanceM' => $h->distance_m, 'climbM' => $h->climb_m, 'replaced' => true, 'implicit' => true])
            ->values()->all();
    }

    /** The series hike behind a date's hike: found, or made from it. New dates copy the latest difficulty and estimates. */
    private function template(TripSeries $series, array $entry, ?TripHike $existing): SeriesHike
    {
        $id = $entry['seriesHikeId'] ?? $existing?->series_hike_id;
        $template = $id !== null
            ? SeriesHike::query()->where('series_id', $series->id)->findOrFail($id)
            : SeriesHike::query()->firstOrNew(['series_id' => $series->id, 'day' => $entry['day']]);
        if (! $template->exists) {
            $template->fill(['starts_time' => $entry['startsTime'], 'ends_time' => $entry['endsTime']]);
        }
        $template->fill(['day' => $entry['day'], 'difficulty' => $entry['difficulty'] ?? $template->difficulty,
            'distance_m' => $entry['distanceM'], 'climb_m' => $entry['climbM']])->save();

        return $template;
    }

    /** A series hike no date uses and with no route goes; one with a recorded route stays for later dates. */
    private function dropIfUnused(string $seriesHikeId): void
    {
        $used = TripHike::query()->where('series_hike_id', $seriesHikeId)->exists()
            || TripRoute::query()->where('series_hike_id', $seriesHikeId)->exists();
        if (! $used) {
            SeriesHike::query()->whereKey($seriesHikeId)->delete();
        }
    }

    private function local($at): string
    {
        return CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('H:i');
    }
}
