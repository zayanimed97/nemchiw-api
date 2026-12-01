<?php

namespace Modules\Trips\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\TripCredits;
use Modules\Identity\Contracts\People;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\TripContactChanged;
use Modules\Shared\Events\TripEdited;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Shared\Places\PlaceStatus;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Services\TripWeatherChecks;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripVehicle;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\Transport;
use Modules\Trips\Support\TripKind;
use Modules\Trips\Support\TripStatus;

use function Illuminate\Support\defer;

final class SaveTrip
{
    private const LOCKED = ['kind', 'startsAt', 'endsAt', 'priceTnd', 'destination'];

    /** Fixed once someone is accepted: what they were accepted with. */
    private const LOCKED_ON_ACCEPT = ['priceTnd', 'womenOnly', 'verifiedOnly'];

    public function __construct(
        private readonly People $people,
        private readonly OrganiserRecords $records,
        private readonly PlaceDirectory $places,
        private readonly TripCredits $credits,
        private readonly TripWeatherChecks $weather,
        private readonly SaveHikes $hikes,
        private readonly RouteMeetups $routes,
    ) {}

    /** @param array<string, mixed> $data validated SaveTripRequest data */
    public function create(string $organiserId, array $data): Trip
    {
        $series = null;
        if (isset($data['seriesId'])) {
            $series = TripSeries::query()->find($data['seriesId']);
            if ($series === null || $series->organiser_id !== $organiserId) {
                throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can add a date to this trip');
            }
            // A new date takes what the series holds; the request only brings the date's own fields.
            $data = array_merge($data, $this->seriesData($series));
        }
        $this->checkHost($organiserId, $data['kind'], (bool) ($data['womenOnly'] ?? false));
        $this->checkRules($data);
        $this->checkTransport(array_merge(self::NO_TRANSPORT, $data));
        $this->checkCommunity($organiserId, $data);
        [$snapshot, $status] = $this->destination($data['destination'], $organiserId);

        $trip = DB::transaction(function () use ($data, $organiserId, $snapshot, $status, $series) {
            $trip = Trip::query()->create(array_merge($this->columns($data), [
                'organiser_id' => $organiserId,
                'destination_kind' => $data['destination']['kind'],
                'destination_id' => $data['destination']['id'],
                'destination' => $snapshot,
                'status' => $status,
                'note' => $data['note'] ?? null,
            ]));
            $trip->forceFill(['series_id' => ($series ?? TripSeries::fromTrip($trip))->id])->save();
            $this->saveVehicles($trip, $data);
            $this->hikes->forDate($trip, $data['hikes'] ?? null, true);
            if (in_array($trip->kind, TripKind::CERTIFIED, true)) {
                // Publishing spends; short of credits, nothing is created (the transaction rolls back).
                $cost = $this->cost($trip);
                $this->credits->spend($organiserId, $trip->id, $cost, $trip->title);
                $trip->forceFill(['credits_spent' => $cost])->save();
            }

            return $trip;
        });
        $this->weather->snapshot($trip, 'create');
        $this->routeLater($trip);

        return $trip;
    }

    /** Distance from the meeting points, after the answer is sent: links and the route service never slow a save. */
    private function routeLater(Trip $trip): void
    {
        defer(fn () => $this->routes->run($trip->fresh() ?? $trip));
    }

    private function cost(Trip $trip): int
    {
        return in_array($trip->kind, TripKind::CERTIFIED, true)
            ? $this->credits->quote(CarbonImmutable::instance($trip->starts_at), CarbonImmutable::instance($trip->ends_at))['credits']
            : 0;
    }

    /** @return array<string, mixed> the series as request data */
    private function seriesData(TripSeries $series): array
    {
        return [
            'kind' => $series->kind,
            'title' => $series->title,
            'description' => $series->description,
            'activities' => $series->activities ?? [],
            'destination' => ['kind' => $series->destination_kind, 'id' => $series->destination_id],
            'tripContact' => $series->contact_phone === null ? null
                : ['name' => $series->contact_name, 'phone' => $series->contact_phone, 'locale' => $series->contact_locale ?? 'ar'],
        ];
    }

    /** @param array<string, mixed> $data */
    public function update(Trip $trip, string $actorId, array $data): Trip
    {
        if ($trip->organiser_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser can change this trip');
        }
        if (! in_array($trip->status, [TripStatus::DRAFT, TripStatus::PUBLISHED], true)) {
            throw new ApiException(ApiErrorCode::TripNotOpen, 'This trip is closed');
        }

        $datesMoved = false;
        $reroute = false;
        $trip = DB::transaction(function () use ($trip, $actorId, $data, &$datesMoved, &$reroute) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            if ($trip->first_accepted_at !== null) {
                foreach (['startsAt', 'endsAt'] as $field) {
                    if (array_key_exists($field, $data) && $this->changes($trip, $field, $data[$field])) {
                        throw new ApiException(ApiErrorCode::TripLocked, 'Dates are fixed once someone is accepted');
                    }
                }
            }
            if ($trip->status === TripStatus::PUBLISHED && array_key_exists('destination', $data) && $this->changes($trip, 'destination', $data['destination'])) {
                throw new ApiException(ApiErrorCode::TripLocked, 'The place is fixed once the trip is published');
            }
            $joined = $trip->joinedCount();
            if ($joined > 0) {
                foreach (self::LOCKED as $field) {
                    if (array_key_exists($field, $data) && $this->changes($trip, $field, $data[$field])) {
                        throw new ApiException(ApiErrorCode::TripLocked, 'Dates, price, kind and place are fixed once someone has joined');
                    }
                }
            }
            if ($trip->hasAccepted()) {
                foreach (self::LOCKED_ON_ACCEPT as $field) {
                    if (array_key_exists($field, $data) && $this->changes($trip, $field, $data[$field])) {
                        throw new ApiException(ApiErrorCode::TripLocked, 'The price, women-only and verified-only are fixed once someone is accepted');
                    }
                }
            }
            if (array_key_exists('seats', $data) && $data['seats'] < max(1, $joined)) {
                throw ValidationException::withMessages(['seats' => "At least {$joined} seats are already paid"]);
            }
            $merged = array_merge($this->current($trip), $data);
            if (array_key_exists('kind', $data)
                && ($data['kind'] === TripKind::HIKE_COMMUNITY) !== ($trip->kind === TripKind::HIKE_COMMUNITY)) {
                // A free community hike can't turn into a paid kind (or back) without publishing anew.
                throw ValidationException::withMessages(['kind' => 'A community hike stays a community hike']);
            }
            if (array_key_exists('kind', $data) || array_key_exists('womenOnly', $data)) {
                $this->checkHost($actorId, $merged['kind'], (bool) ($data['womenOnly'] ?? $trip->women_only));
            }
            $this->checkRules($merged, array_keys($data));
            if (array_intersect([...self::TRANSPORT_FIELDS, 'endsAt'], array_keys($data)) !== []) {
                $this->checkTransport($merged);
            }
            if (array_intersect(self::TRANSPORT_FIELDS, array_keys($data)) !== []) {
                $this->checkHeldSeats($trip, $merged);
            }
            if (array_intersect(['seats', 'startsAt'], array_keys($data)) !== []) {
                $this->checkCommunity($trip->organiser_id, array_merge($merged, ['seats' => $data['seats'] ?? $trip->seats]), $trip->id);
            }
            $columns = $this->columns(Arr::only($merged, array_keys($data)));
            if (array_key_exists('note', $data)) {
                $columns['note'] = $data['note'];
            }
            if (array_key_exists('destination', $data)) {
                [$snapshot, $status] = $this->destination($data['destination'], $actorId);
                $columns += ['destination_kind' => $data['destination']['kind'], 'destination_id' => $data['destination']['id'], 'destination' => $snapshot, 'status' => $status];
            }
            $edited = array_values(array_filter(
                ['meetupAt', 'meetupUrl'],
                fn (string $field) => array_key_exists($field, $data) && $this->changes($trip, $field, $data[$field]),
            ));
            $contactChanged = array_key_exists('tripContact', $data);
            $datesMoved = (array_key_exists('startsAt', $data) && $this->changes($trip, 'startsAt', $data['startsAt']))
                || (array_key_exists('endsAt', $data) && $this->changes($trip, 'endsAt', $data['endsAt']));
            $kindChanged = array_key_exists('kind', $data) && $this->changes($trip, 'kind', $data['kind']);
            $reroute = (array_key_exists('meetupUrl', $data) && $this->changes($trip, 'meetupUrl', $data['meetupUrl']))
                || (array_key_exists('driversMeetupUrl', $data) && ($data['driversMeetupUrl'] ?? null) !== $trip->drivers_meetup_url)
                || array_key_exists('destination_id', $columns) && $columns['destination_id'] !== $trip->getOriginal('destination_id');
            if ($reroute) {
                $trip->forceFill(RouteMeetups::reset());
            }
            $trip->fill($columns)->save();
            $this->saveVehicles($trip, $data);
            if (array_key_exists('hikes', $data) || $datesMoved || $kindChanged) {
                $this->hikes->forDate($trip, $data['hikes'] ?? null, false);
            }
            if (($datesMoved || $kindChanged) && $trip->credits_spent !== null) {
                // Before anyone is accepted the cost follows the dates: more spends, less gives back.
                $cost = $this->cost($trip);
                $this->credits->settle($trip->organiser_id, $trip->id, $cost, $trip->title);
                $trip->forceFill(['credits_spent' => $cost])->save();
            }
            if ($contactChanged) {
                event(new TripContactChanged($trip->id));
            }
            if ($edited !== [] && $trip->status === TripStatus::PUBLISHED) {
                event(new TripEdited($trip->id, $trip->organiser_id, $edited));
            }

            return $trip;
        });
        if ($datesMoved) {
            $this->weather->snapshot($trip, 'date_change');
        }
        if ($reroute) {
            $this->routeLater($trip);
        }

        return $trip;
    }

    private const TRANSPORT_FIELDS = ['transport', 'vehicles', 'driversMeetupUrl', 'driversMeetupAt'];

    private const NO_TRANSPORT = ['transport' => Transport::ON_SITE, 'vehicles' => [], 'driversMeetupUrl' => null, 'driversMeetupAt' => null];

    /** On site: no vehicle. Together: one vehicle. Both: one vehicle and where the drivers meet, before the end. */
    private function checkTransport(array $data): void
    {
        $errors = [];
        $vehicles = count($data['vehicles'] ?? []);
        $drivers = ($data['driversMeetupUrl'] ?? null) !== null || ($data['driversMeetupAt'] ?? null) !== null;
        if ($data['transport'] === Transport::ON_SITE && $vehicles > 0) {
            $errors['vehicles'] = 'Everyone meets on site: no vehicle';
        }
        if ($data['transport'] !== Transport::ON_SITE && $vehicles !== 1) {
            $errors['vehicles'] = 'Name the vehicle and its seats';
        }
        if ($data['transport'] !== Transport::BOTH && $drivers) {
            $errors['driversMeetupUrl'] = 'Only with both: drivers meet elsewhere';
        }
        if ($data['transport'] === Transport::BOTH) {
            if (($data['driversMeetupUrl'] ?? null) === null) {
                $errors['driversMeetupUrl'] = 'Where do people who drive meet?';
            }
            if (($data['driversMeetupAt'] ?? null) === null) {
                $errors['driversMeetupAt'] = 'When do people who drive meet?';
            } elseif (CarbonImmutable::parse($data['driversMeetupAt'])->greaterThanOrEqualTo(CarbonImmutable::parse($data['endsAt']))) {
                $errors['driversMeetupAt'] = 'Meet before the trip ends';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Seats held from accept can't be taken away, and nobody accepted can be stranded. */
    private function checkHeldSeats(Trip $trip, array $merged): void
    {
        $held = $trip->vehicleSeatsHeld();
        $seats = array_sum(array_column($merged['vehicles'], 'seats'));
        $locked = fn (string $why) => new ApiException(ApiErrorCode::TransportLocked, $why);
        if ($held > 0 && ($merged['transport'] === Transport::ON_SITE || $seats < $held)) {
            throw $locked("{$held} seats are held in the vehicle");
        }
        if ($merged['transport'] === Transport::TOGETHER) {
            $driving = TripRequest::query()->where('trip_id', $trip->id)
                ->whereIn('status', [RequestStatus::ACCEPTED, RequestStatus::JOINED])
                ->withCount('members')->get()
                ->contains(fn (TripRequest $r) => $r->vehicle_seats < $r->members_count);
            if ($driving) {
                throw $locked('Someone accepted comes by car');
            }
        }
    }

    private function saveVehicles(Trip $trip, array $data): void
    {
        if (! array_key_exists('vehicles', $data)) {
            return;
        }
        TripVehicle::query()->where('trip_id', $trip->id)->delete();
        foreach (array_values($data['vehicles']) as $i => $vehicle) {
            TripVehicle::query()->create(['trip_id' => $trip->id, 'position' => $i, 'type' => $vehicle['type'], 'seats' => $vehicle['seats']]);
        }
    }

    public const COMMUNITY_PER_MONTH = 2;

    public const COMMUNITY_SEATS = 12;

    /** Community hikes are free: 12 people at most, 2 a Tunis month per host (cancelled ones don't count). */
    private function checkCommunity(string $hostId, array $data, ?string $exceptTripId = null): void
    {
        if ($data['kind'] !== TripKind::HIKE_COMMUNITY) {
            return;
        }
        if (isset($data['seats']) && $data['seats'] > self::COMMUNITY_SEATS) {
            throw ValidationException::withMessages(['seats' => 'A community hike takes 12 people at most']);
        }
        $month = CarbonImmutable::parse($data['startsAt'])->setTimezone('Africa/Tunis')->startOfMonth();
        $count = Trip::query()->where('organiser_id', $hostId)->where('kind', TripKind::HIKE_COMMUNITY)
            ->where('status', '!=', TripStatus::CANCELLED)
            ->when($exceptTripId !== null, fn ($q) => $q->whereKeyNot($exceptTripId))
            ->where('starts_at', '>=', $month->utc()->format('Y-m-d H:i:s.v'))
            ->where('starts_at', '<', $month->addMonth()->utc()->format('Y-m-d H:i:s.v'))
            ->count();
        if ($count >= self::COMMUNITY_PER_MONTH) {
            throw new ApiException(ApiErrorCode::CommunityLimit, 'Two community hikes a month', details: ['month' => $month->format('Y-m')]);
        }
    }

    private function checkHost(string $userId, string $kind, bool $womenOnly): void
    {
        $readiness = $this->people->tripReadiness($userId);
        if (! $readiness['ready']) {
            throw new ApiException(ApiErrorCode::NotTripReady, 'Finish your trip-ready profile first');
        }
        // Whoever leads strangers has passed the face check, community hosts included (lean plan L.2 review).
        if (! $readiness['verifiedPhoto']) {
            throw new ApiException(ApiErrorCode::VerifiedRequired, 'Pass the photo check before hosting a trip');
        }
        if ($womenOnly && $readiness['gender'] !== 'female') {
            throw new ApiException(ApiErrorCode::WomenOnlyRequired, 'Only a woman can host a women-only trip');
        }
        if (in_array($kind, TripKind::CERTIFIED, true) && ! $this->records->isCertified($userId)) {
            throw new ApiException(ApiErrorCode::NotCertified, 'Camping trips and pro hikes need a certified organiser');
        }
        if ($kind === TripKind::HIKE_COMMUNITY && $this->records->isCertified($userId)) {
            // A certified organiser publishes pro hikes, which cost credits.
            throw ValidationException::withMessages(['kind' => 'Certified organisers publish pro hikes']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $changed  keys sent on PATCH; null on create. An unchanged start may be in the past,
     *                                      and an older multi-day hike keeps its dates until they change.
     */
    private function checkRules(array $data, ?array $changed = null): void
    {
        $now = CarbonImmutable::now();
        $starts = CarbonImmutable::parse($data['startsAt']);
        $errors = [];
        if (($changed === null || in_array('startsAt', $changed, true)) && $starts->lessThanOrEqualTo($now)) {
            $errors['startsAt'] = 'The trip must start in the future';
        }
        if (CarbonImmutable::parse($data['endsAt'])->lessThanOrEqualTo($starts)) {
            $errors['endsAt'] = 'The trip must end after it starts';
        }
        $dated = $changed === null || array_intersect(['kind', 'startsAt', 'endsAt'], $changed) !== [];
        $tunis = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone('Africa/Tunis')->toDateString();
        if ($dated && $data['kind'] !== TripKind::CAMPING && $tunis($data['startsAt']) !== $tunis($data['endsAt'])) {
            $errors['endsAt'] = 'A hike ends on the day it starts';
        }
        if (CarbonImmutable::parse($data['meetupAt'])->greaterThan($starts)) {
            $errors['meetupAt'] = 'Meet before the trip starts';
        }
        $community = $data['kind'] === TripKind::HIKE_COMMUNITY;
        if ($community && $data['priceTnd'] !== null) {
            $errors['priceTnd'] = 'Community hikes are free';
        }
        if (! $community && $data['priceTnd'] === null) {
            $errors['priceTnd'] = 'Set a price per person';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param array{kind: string, id: string} $destination @return array{0: array<string, mixed>, 1: string} */
    private function destination(array $destination, string $hostId): array
    {
        $place = $this->places->find($destination['kind'], $destination['id']);
        $usable = $place !== null && ($place['status'] === PlaceStatus::LIVE
            || ($place['status'] === PlaceStatus::PENDING && $place['createdBy'] === $hostId));
        if (! $usable) {
            throw ValidationException::withMessages(['destination' => 'Choose a place on the map']);
        }
        $snapshot = Arr::only($place, ['name', 'governorate', 'latitude', 'longitude', 'cover']);

        return [$snapshot, $place['status'] === PlaceStatus::LIVE ? TripStatus::PUBLISHED : TripStatus::DRAFT];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function columns(array $data): array
    {
        $map = ['kind' => 'kind', 'title' => 'title', 'description' => 'description', 'meetupUrl' => 'meetup_url',
            'meetupAt' => 'meetup_at', 'startsAt' => 'starts_at', 'endsAt' => 'ends_at', 'seats' => 'seats',
            'priceTnd' => 'price_tnd', 'womenOnly' => 'women_only', 'verifiedOnly' => 'verified_only',
            'transport' => 'transport', 'driversMeetupUrl' => 'drivers_meetup_url', 'driversMeetupAt' => 'drivers_meetup_at',
            'activities' => 'activities'];
        $columns = [];
        if (array_key_exists('tripContact', $data)) {
            $contact = $data['tripContact'];
            $columns['contact_name'] = $contact['name'] ?? null;
            $columns['contact_phone'] = $contact['phone'] ?? null;
            $columns['contact_locale'] = $contact['locale'] ?? null;
        }
        foreach ($map as $key => $column) {
            if (array_key_exists($key, $data)) {
                $columns[$column] = in_array($key, ['meetupAt', 'startsAt', 'endsAt', 'driversMeetupAt'], true) && $data[$key] !== null
                    ? CarbonImmutable::parse($data[$key])->utc()
                    : $data[$key];
            }
        }
        // Women-only implies verified-only: a woman's photo has to pass the check.
        if (($columns['women_only'] ?? false) === true) {
            $columns['verified_only'] = true;
        }

        return $columns;
    }

    /** @return array<string, mixed> the trip as request data, for cross-field checks on PATCH */
    private function current(Trip $trip): array
    {
        return [
            'kind' => $trip->kind, 'meetupAt' => $trip->meetup_at->toIso8601String(),
            'startsAt' => $trip->starts_at->toIso8601String(), 'endsAt' => $trip->ends_at->toIso8601String(),
            'priceTnd' => $trip->price_tnd,
            'transport' => $trip->transport,
            'vehicles' => $trip->vehicles()->get(['type', 'seats'])->map(fn (TripVehicle $v) => ['type' => $v->type, 'seats' => $v->seats])->all(),
            'driversMeetupUrl' => $trip->drivers_meetup_url,
            'driversMeetupAt' => $trip->drivers_meetup_at?->toIso8601String(),
        ];
    }

    private function changes(Trip $trip, string $field, mixed $value): bool
    {
        return match ($field) {
            'kind' => $value !== $trip->kind,
            'priceTnd' => $value !== $trip->price_tnd,
            'startsAt' => ! CarbonImmutable::parse($value)->equalTo($trip->starts_at),
            'endsAt' => ! CarbonImmutable::parse($value)->equalTo($trip->ends_at),
            'destination' => $value['kind'] !== $trip->destination_kind || $value['id'] !== $trip->destination_id,
            'meetupAt' => ! CarbonImmutable::parse($value)->equalTo($trip->meetup_at),
            'meetupUrl' => $value !== $trip->meetup_url,
            'womenOnly' => (bool) $value !== $trip->women_only,
            'verifiedOnly' => (bool) $value !== $trip->verified_only,
        };
    }
}
