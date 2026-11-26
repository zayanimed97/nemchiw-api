<?php

namespace Modules\Safety\Services;

use Carbon\CarbonImmutable;
use Modules\Bookings\Contracts\Stays;
use Modules\Identity\Contracts\People;
use Modules\Safety\Models\SafetyMember;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Models\SafetySetting;
use Modules\Safety\Models\SafetyStatus;
use Modules\Safety\Outings\Outing;
use Modules\Safety\Support\Distance;
use Modules\Trips\Contracts\TripRequests;

/** Everything the messages say about one network, read once at a moment. */
final class NetworkState
{
    /** A phone that had data this recently counts as reachable. */
    public const REACHABLE_MINUTES = 15;

    /** Within this of the place counts as arrived: wide enough for an organiser's rough pin. */
    public const ARRIVAL_METRES = 3000;

    /**
     * @param  array<string, array{index: int, userId: string, firstName: string, phone: ?string, familiesCanCall: bool}>  $members  by user id
     * @param  array<int, SafetyStatus>  $statuses  by member index
     * @param  array<string, string>  $firstNames  by user id (uploaders included)
     * @param  array{title: string|array<string, string>, startsAt: CarbonImmutable, endsAt: CarbonImmutable, lat: ?float, lng: ?float, organiserName: ?string, organiserPhone: ?string}  $subject
     */
    private function __construct(
        public readonly SafetyNetwork $network,
        public readonly CarbonImmutable $now,
        private readonly array $members,
        private readonly array $statuses,
        private readonly array $firstNames,
        private readonly array $subject,
    ) {}

    public static function load(SafetyNetwork $network, CarbonImmutable $now): self
    {
        $people = app(People::class);
        $rows = SafetyMember::query()->where('network_id', $network->id)->orderBy('member_index')->get();
        $statuses = SafetyStatus::query()->where('network_id', $network->id)->get()->keyBy('member_index')->all();
        $ids = $rows->pluck('user_id')->merge(collect($statuses)->pluck('via_user_id'))->unique()->values()->all();
        $profiles = $people->publicProfiles($ids);
        $calling = SafetySetting::query()->whereIn('user_id', $ids)->pluck('families_can_call', 'user_id');
        $members = [];
        foreach ($rows as $row) {
            $members[$row->user_id] = [
                'index' => $row->member_index,
                'userId' => $row->user_id,
                'firstName' => (string) ($profiles[$row->user_id]['firstName'] ?? ''),
                'phone' => $people->phone($row->user_id),
                'familiesCanCall' => (bool) ($calling[$row->user_id] ?? false),
            ];
        }
        $firstNames = collect($profiles)->map(fn ($p) => (string) ($p['firstName'] ?? ''))->all();

        return new self($network, $now, $members, $statuses, $firstNames, self::subject($network, $members));
    }

    /** @param  array<string, array{firstName: string, phone: ?string}>  $members */
    private static function subject(SafetyNetwork $network, array $members): array
    {
        if ($network->kind === 'trip') {
            $trip = app(TripRequests::class)->trip($network->subject_id);
            $organiser = $members[$network->organiser_id ?? ''] ?? null;

            return [
                'title' => (string) ($trip['title'] ?? ''), 'startsAt' => CarbonImmutable::parse($trip['startsAt'] ?? $network->created_at), 'endsAt' => CarbonImmutable::parse($trip['endsAt'] ?? $network->ends_at),
                'lat' => $trip['latitude'] ?? null, 'lng' => $trip['longitude'] ?? null,
                'organiserName' => $organiser['firstName'] ?? null, 'organiserPhone' => $organiser['phone'] ?? null,
            ];
        }
        if ($network->kind === 'outing') {
            $outing = Outing::query()->find($network->id);

            // No organiser on an outing: nobody's number is listed first.
            return [
                'title' => (string) ($outing->name ?? ''), 'startsAt' => CarbonImmutable::parse($outing->starts_at ?? $network->created_at), 'endsAt' => CarbonImmutable::parse($network->ends_at),
                'lat' => $outing?->place_lat, 'lng' => $outing?->place_lng,
                'organiserName' => null, 'organiserPhone' => null,
            ];
        }
        $stay = app(Stays::class)->safetyContext($network->subject_id);

        return [
            'title' => $stay['centreName'] ?? [], 'startsAt' => CarbonImmutable::parse($stay['startsAt'] ?? $network->created_at), 'endsAt' => CarbonImmutable::parse($stay['endsAt'] ?? $network->ends_at),
            'lat' => $stay['latitude'] ?? null, 'lng' => $stay['longitude'] ?? null,
            'organiserName' => null, 'organiserPhone' => $stay['centrePhone'] ?? null,
        ];
    }

    public function isStay(): bool
    {
        return $this->network->kind === 'stay';
    }

    public function title(string $locale): string
    {
        $title = $this->subject['title'];

        return is_array($title) ? (string) ($title[$locale] ?? $title['fr'] ?? $title['en'] ?? $title['ar'] ?? '') : $title;
    }

    public function organiserName(string $locale): string
    {
        return $this->subject['organiserName'] ?? $this->title($locale);
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->subject['endsAt'];
    }

    public function startsAt(): CarbonImmutable
    {
        return $this->subject['startsAt'];
    }

    /**
     * When the member was first known to be within ARRIVAL_METRES of the place: their latest
     * position, if close enough and taken no earlier than an hour before the start (someone who
     * lives nearby hasn't "arrived" days early). Null when unknown.
     */
    public function arrivedAt(string $userId): ?CarbonImmutable
    {
        $m = $this->member($userId);
        if ($m === null || $m['distanceM'] === null || $m['positionAt'] === null || $m['distanceM'] > self::ARRIVAL_METRES) {
            return null;
        }

        return $m['positionAt']->gte($this->startsAt()->subHour()) ? $m['positionAt'] : null;
    }

    /**
     * A contact's arrival message is due once any of their members arrived, or an hour after the start.
     *
     * @param  list<string>  $userIds
     */
    public function arrivalDue(array $userIds): bool
    {
        if ($this->now->gte($this->startsAt()->addHour())) {
            return true;
        }
        foreach ($userIds as $id) {
            if ($this->arrivedAt($id) !== null) {
                return true;
            }
        }

        return false;
    }

    public function size(): int
    {
        return count($this->members);
    }

    /** @return list<array{index: int, userId: string, firstName: string, phone: ?string, familiesCanCall: bool}> */
    public function members(): array
    {
        return array_values($this->members);
    }

    /**
     * @return array{index: int, firstName: string, heardAt: ?CarbonImmutable, viaFirstName: ?string, viaSelf: bool, battery: ?int, hasData: bool, sharingOff: bool, position: ?array{lat: float, lng: float}, distanceM: ?int}|null
     */
    public function member(string $userId): ?array
    {
        $m = $this->members[$userId] ?? null;
        if ($m === null) {
            return null;
        }
        $s = $this->statuses[$m['index']] ?? null;
        $position = $s !== null && $s->lat !== null && $s->lng !== null ? ['lat' => $s->lat, 'lng' => $s->lng] : null;

        return [
            'index' => $m['index'],
            'firstName' => $m['firstName'],
            'heardAt' => $s === null ? null : CarbonImmutable::instance($s->status_at),
            'viaFirstName' => $s === null ? null : ($this->firstNames[$s->via_user_id] ?? null),
            'viaSelf' => $s !== null && $s->via_user_id === $userId,
            'battery' => $s?->battery,
            'hasData' => (bool) $s?->has_data,
            'sharingOff' => (bool) $s?->sharing_off,
            'position' => $position,
            'positionAt' => $s?->position_at === null ? null : CarbonImmutable::instance($s->position_at),
            'distanceM' => $position !== null && $this->subject['lat'] !== null && $this->subject['lng'] !== null
                ? Distance::metres($position['lat'], $position['lng'], (float) $this->subject['lat'], (float) $this->subject['lng'])
                : null,
        ];
    }

    /** Members heard from in the last `$minutes`. */
    public function heardWithin(int $minutes): int
    {
        $since = $this->now->subMinutes($minutes);

        return count(array_filter($this->statuses, fn (SafetyStatus $s) => $s->status_at->gte($since)));
    }

    /** When any phone in the group last had data (an upload needs data, so its arrival counts), or null. */
    public function lastDataAt(): ?CarbonImmutable
    {
        $at = collect($this->statuses)->map(fn (SafetyStatus $s) => max(
            $s->received_at->getTimestamp(),
            $s->has_data ? $s->status_at->getTimestamp() : 0,
        ))->max();

        return $at === null ? null : CarbonImmutable::createFromTimestamp($at);
    }

    /**
     * Numbers a contact can call: the organiser (or the centre) always first, then up to two campers
     * who said families may call them and whose phone had data in the last 15 minutes, freshest first.
     * Never the members the message is about.
     *
     * @param  string|list<string>  $exceptUserIds
     * @return list<array{firstName: string, phone: string, organiser: bool, reachable: bool}>
     */
    public function reachable(string|array $exceptUserIds): array
    {
        $except = (array) $exceptUserIds;
        $out = [];
        $organiserId = $this->network->organiser_id;
        if ($this->subject['organiserPhone'] !== null) {
            $organiserStatus = $organiserId !== null && isset($this->members[$organiserId]) ? ($this->statuses[$this->members[$organiserId]['index']] ?? null) : null;
            $out[] = [
                'firstName' => (string) ($this->subject['organiserName'] ?? ''),
                'phone' => $this->subject['organiserPhone'],
                'organiser' => true,
                'reachable' => $organiserStatus !== null && $this->fresh($organiserStatus),
            ];
        }
        $campers = collect($this->members)
            ->filter(fn ($m) => ! in_array($m['userId'], $except, true) && $m['userId'] !== $organiserId && $m['familiesCanCall'] && $m['phone'] !== null)
            ->map(fn ($m) => [$m, $this->statuses[$m['index']] ?? null])
            ->filter(fn ($pair) => $pair[1] !== null && $this->fresh($pair[1]))
            ->sortByDesc(fn ($pair) => $pair[1]->status_at->getTimestamp())
            ->take(2)
            ->map(fn ($pair) => ['firstName' => $pair[0]['firstName'], 'phone' => (string) $pair[0]['phone'], 'organiser' => false, 'reachable' => true]);

        return [...$out, ...$campers->values()->all()];
    }

    private function fresh(SafetyStatus $s): bool
    {
        return ! $s->sharing_off && $s->has_data && $s->status_at->gte($this->now->subMinutes(self::REACHABLE_MINUTES));
    }
}
