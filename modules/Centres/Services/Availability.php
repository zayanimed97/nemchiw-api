<?php

namespace Modules\Centres\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Centres\Contracts\HeldPlaces;
use Modules\Centres\Models\AllocationRule;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;

/**
 * Places for the app. An option's allocation for a night is the newest exception rule covering
 * it, else its default; a limited extra's is its stock. Left = allocation − held, never below
 * zero, and for a stay the tightest night counts. Nights are Tunis calendar dates.
 */
final class Availability
{
    public function __construct(private readonly HeldPlaces $held) {}

    public function allocation(string $centreId, string $subjectId, CarbonImmutable $night): int
    {
        $option = StayOption::query()->where('centre_id', $centreId)->find($subjectId);
        if ($option === null) {
            return (int) CentreExtra::query()->where('centre_id', $centreId)->whereKey($subjectId)->value('stock');
        }

        return $this->forNight($option, $night, $this->rules($centreId, $night, $night));
    }

    /** @return array{options: array<string, int>, extras: array<string, int|null>} */
    public function left(string $centreId, CarbonImmutable $checkIn, int $nights): array
    {
        $first = $checkIn->startOfDay();
        $last = $first->addDays($nights - 1);
        $rules = $this->rules($centreId, $first, $last);
        $held = $this->held->held($centreId, $first, $last);
        $options = [];
        foreach (StayOption::query()->where('centre_id', $centreId)->orderBy('position')->get() as $option) {
            $options[$option->id] = $this->tightest($first, $nights, $held, $option->id, fn (CarbonImmutable $night) => $this->forNight($option, $night, $rules));
        }
        $extras = [];
        foreach (CentreExtra::query()->where('centre_id', $centreId)->orderBy('position')->get() as $extra) {
            $extras[$extra->id] = $extra->stock === null ? null : $this->tightest($first, $nights, $held, $extra->id, fn () => (int) $extra->stock);
        }

        return ['options' => $options, 'extras' => $extras];
    }

    /**
     * The nights ahead as the manager's grid: per night and option, the allocation, what's held,
     * and whether an exception rule set it.
     *
     * @return list<array{date: string, options: array<string, array{allocation: int, held: int, exception: bool}>}>
     */
    public function nights(string $centreId, CarbonImmutable $from, int $days): array
    {
        $first = $from->startOfDay();
        $last = $first->addDays($days - 1);
        $rules = $this->rules($centreId, $first, $last);
        $held = $this->held->held($centreId, $first, $last);
        $options = StayOption::query()->where('centre_id', $centreId)->orderBy('position')->get();
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $night = $first->addDays($i);
            $date = $night->format('Y-m-d');
            $row = [];
            foreach ($options as $option) {
                $row[$option->id] = [
                    'allocation' => $this->forNight($option, $night, $rules),
                    'held' => $held[$date][$option->id] ?? 0,
                    'exception' => $this->ruleFor($option, $night, $rules) !== null,
                ];
            }
            $out[] = ['date' => $date, 'options' => $row];
        }

        return $out;
    }

    /** @param  array<string, array<string, int>>  $held */
    private function tightest(CarbonImmutable $first, int $nights, array $held, string $id, \Closure $allocation): int
    {
        $left = PHP_INT_MAX;
        for ($i = 0; $i < $nights; $i++) {
            $night = $first->addDays($i);
            $left = min($left, max(0, $allocation($night) - ($held[$night->format('Y-m-d')][$id] ?? 0)));
        }

        return $left;
    }

    /** @param  Collection<int, AllocationRule>  $rules  newest first */
    private function forNight(StayOption $option, CarbonImmutable $night, Collection $rules): int
    {
        return $this->ruleFor($option, $night, $rules)?->places ?? $option->default_allocation;
    }

    /** @param  Collection<int, AllocationRule>  $rules  newest first */
    private function ruleFor(StayOption $option, CarbonImmutable $night, Collection $rules): ?AllocationRule
    {
        $date = $night->format('Y-m-d');

        return $rules->first(fn (AllocationRule $rule) => $rule->starts_on->format('Y-m-d') <= $date && $rule->ends_on->format('Y-m-d') >= $date
            && ($rule->weekdays === null || in_array($night->dayOfWeekIso, $rule->weekdays, true))
            && ($rule->option_ids === null || in_array($option->id, $rule->option_ids, true)));
    }

    /** @return Collection<int, AllocationRule> */
    private function rules(string $centreId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AllocationRule::query()->where('centre_id', $centreId)
            ->where('starts_on', '<=', $to->format('Y-m-d').' 23:59:59.999')->where('ends_on', '>=', $from->format('Y-m-d'))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }
}
