<?php

namespace Modules\Trips\Services;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\TripCredits;
use Modules\Trips\Models\Trip;

/**
 * Whether cancelling gives the credits back. An organiser's cancel refunds when nobody was ever
 * accepted, or when a day of the trip turned to avoid since it was published (or its dates last
 * moved) and it starts within 7 days. The system's cancel always refunds; the team's never.
 */
final class CancelRefunds
{
    public const WEATHER_WINDOW_DAYS = 7;

    public function __construct(private readonly TripCredits $credits, private readonly TripWeatherChecks $weather) {}

    /** @return array{refundable: int, refundReason: ?string, weather: 'ok'|'unavailable'|'not_needed', then: ?array, now: ?array} */
    public function decide(Trip $trip, string $by): array
    {
        $spent = $this->credits->spentOn($trip->id);
        $none = ['refundable' => 0, 'refundReason' => null, 'weather' => 'not_needed', 'then' => null, 'now' => null];
        if ($spent === 0 || $by === 'admin') {
            return $none;
        }
        if ($by === 'system') {
            return array_merge($none, ['refundable' => $spent, 'refundReason' => 'system']);
        }
        if ($trip->first_accepted_at === null) {
            return array_merge($none, ['refundable' => $spent, 'refundReason' => 'none_accepted']);
        }
        if ($trip->starts_at->greaterThan(CarbonImmutable::now()->addDays(self::WEATHER_WINDOW_DAYS))) {
            return $none;
        }
        $now = $this->weather->forTrip($trip);
        if ($now === null) {
            return array_merge($none, ['weather' => 'unavailable']);
        }
        $then = $this->weather->lastBeforeCancel($trip->id);
        $turned = $then['known'] && self::hasAvoid($now) && ! self::hasAvoid($then['days']);

        return ['refundable' => $turned ? $spent : 0, 'refundReason' => $turned ? 'weather' : null, 'weather' => 'ok',
            'then' => $then['known'] ? $then['days'] : null, 'now' => $now];
    }

    /** @param list<array{verdict: ?string}> $days */
    private static function hasAvoid(array $days): bool
    {
        foreach ($days as $day) {
            if (($day['verdict'] ?? null) === 'avoid') {
                return true;
            }
        }

        return false;
    }
}
