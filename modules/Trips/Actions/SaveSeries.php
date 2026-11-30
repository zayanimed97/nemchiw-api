<?php

namespace Modules\Trips\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Support\TripStatus;

/**
 * Edits what every date of a series shares. Future dates nobody has been accepted on follow;
 * a date with an accepted or joined camper keeps what they were accepted with.
 */
final class SaveSeries
{
    public function __construct(private readonly SaveTrip $trips, private readonly SaveHikes $hikes) {}

    /** @param array<string, mixed> $data any of kind, title, description, destination, tripContact */
    public function update(TripSeries $series, string $actorId, array $data): TripSeries
    {
        if ($series->organiser_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can change this trip');
        }

        return DB::transaction(function () use ($series, $actorId, $data) {
            $followers = $series->dates()
                ->whereIn('status', [TripStatus::DRAFT, TripStatus::PUBLISHED])
                ->where('starts_at', '>', now())
                ->get()
                ->reject(fn (Trip $trip) => $trip->hasAccepted());
            $updated = null;
            $shared = array_diff_key($data, ['hikes' => true]);
            foreach ($followers as $trip) {
                $updated = $this->trips->update($trip, $actorId, $shared);
            }
            if (array_key_exists('hikes', $data)) {
                // The series' hikes, then the same on every follower (hand-moved times stay).
                $this->hikes->forSeries($series, $data['hikes'], $followers->map(fn (Trip $t) => $t->fresh()));
            }
            $columns = [];
            foreach (['kind' => 'kind', 'title' => 'title', 'description' => 'description', 'activities' => 'activities'] as $key => $column) {
                if (array_key_exists($key, $data)) {
                    $columns[$column] = $data[$key];
                }
            }
            if (array_key_exists('tripContact', $data)) {
                $columns['contact_name'] = $data['tripContact']['name'] ?? null;
                $columns['contact_phone'] = $data['tripContact']['phone'] ?? null;
                $columns['contact_locale'] = $data['tripContact']['locale'] ?? null;
            }
            if (array_key_exists('destination', $data)) {
                // A followed date validated the place; take its snapshot. With no follower the series keeps its own.
                $columns['destination_kind'] = $data['destination']['kind'];
                $columns['destination_id'] = $data['destination']['id'];
                if ($updated !== null) {
                    $columns['destination'] = $updated->destination;
                }
            }
            $series->fill($columns)->save();

            return $series->fresh();
        });
    }
}
