<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoContent as C;
use Database\Seeders\Demo\DemoPhotos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Billing\Services\CreditLedger;
use Modules\Billing\Services\TripCost;
use Modules\Media\Services\PhotoStore;
use Modules\Media\Services\PlacePhotoStore;
use Modules\Media\Services\ReceiptPhotoStore;
use Modules\Media\Services\ReviewPhotoStore;
use Modules\Reviews\Actions\Recount;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripSeries;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * A year of believable activity for the sales video and demos: places with real photos, 120
 * campers, 8 organisers, 6 partner centres, trips, chats, reviews, credits and stays.
 *
 * Local only, on an empty database:
 *   php artisan migrate:fresh --seed --seeder="Database\Seeders\DemoSeeder"
 * Sign in on the phone with the demo organiser's number (+216 55 000 001); the code is the last
 * "Code for +216******" line in storage/logs/laravel.log. Centre managers: +216 56 000 001 to 006.
 */
final class DemoSeeder extends Seeder
{
    public const DEMO_PHONE = '+21655000001';

    private const TZ = 'Africa/Tunis';

    private DemoPhotos $photos;

    private CarbonImmutable $now;

    // Seeded, so the demo data is the same on every run.
    private Randomizer $rng;

    /** @var array<string, array{id: string, first: string, gender: string, since: CarbonImmutable}> */
    private array $people = [];

    /** @var list<string> camper ids */
    private array $campers = [];

    /** @var array<string, list<string>> user id => busy Y-m-d days */
    private array $busy = [];

    /** @var array<string, list<string>> place key => photo bytes for review photos */
    private array $placeBytes = [];

    /** @var array<string, int> */
    private array $stats = [];

    /** @var array<string, int> next face per gender */
    private array $faces = ['female' => 0, 'male' => 0];

    /** @var list<int|string> faces already on the trip being filled */
    private array $tripFaces = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seed never runs in production.');
        }
        if (DB::table('users')->exists()) {
            throw new RuntimeException('The database is not empty. Run: php artisan migrate:fresh --seed --seeder="Database\Seeders\DemoSeeder"');
        }
        $this->rng = new Randomizer(new Mt19937(2026));
        $this->now = CarbonImmutable::now(self::TZ);
        $this->photos = new DemoPhotos;

        $this->command?->info('Places and photos (first run downloads them)…');
        Artisan::call('spots:import');
        $this->places();

        $this->command?->info('People…');
        DB::table('billing_settings')->insert(['rib' => '08 006 0123456789012 34', 'holder_name' => 'Nemchiw SARL', 'created_at' => $this->utc($this->now), 'updated_at' => $this->utc($this->now)]);
        $organisers = $this->organisers();
        $this->campersCreate(120);

        $this->command?->info('A year of trips…');
        DB::transaction(function () use ($organisers) {
            foreach ($organisers as $i => $o) {
                $this->tripsFor($o, $i === 0);
            }
            $this->communityHikes();
            $this->friends($organisers[0]['id']);
        });
        TripSeries::backfill(); // one series per trip, as the S.3a migration did for older trips
        TripHike::backfill(); // each hike trip its one hike, as the hikes migration did
        // Illustrative: hikes are moderate unless said otherwise; camping weekends offer stargazing.
        DB::table('series_hikes')->update(['difficulty' => 'moderate']);
        DB::table('trip_hikes')->update(['difficulty' => 'moderate']);
        DB::table('trips')->where('kind', 'camping')->update(['activities' => json_encode(['stargazing'])]);
        DB::table('trip_series')->where('kind', 'camping')->update(['activities' => json_encode(['stargazing'])]);

        $this->command?->info('Centres and stays…');
        DB::transaction(fn () => $this->centresAndStays());

        $this->command?->info('Credits, counters and ratings…');
        DB::transaction(function () {
            $this->credits();
            $this->counters();
            $this->ratings();
        });
        $this->photos->saveCredits();

        foreach ($this->stats as $k => $v) {
            $this->command?->line(sprintf('  %-22s %d', $k, $v));
        }
        $this->command?->info('Sign in with '.self::DEMO_PHONE.' (code: last "Code for" line in storage/logs/laravel.log).');
    }

    // ---------------------------------------------------------------- places

    private function places(): void
    {
        $store = app(PlacePhotoStore::class);
        foreach (C::SPOT_PHOTOS as $id => $query) {
            $this->placePhotos($store, 'spot', $id, $query);
        }
        foreach (C::trails() as $t) {
            DB::table('trails')->insert([
                'id' => $t['id'], 'name' => json_encode($t['name'], JSON_UNESCAPED_UNICODE), 'description' => json_encode($t['desc'], JSON_UNESCAPED_UNICODE),
                'latitude' => $t['lat'], 'longitude' => $t['lng'], 'governorate' => $t['gov'], 'distance_km' => $t['km'],
                'elevation_gain_m' => $t['gain'], 'duration_min' => $t['min'], 'difficulty' => $t['difficulty'], 'shape' => $t['shape'],
                'water_on_route' => $t['water'], 'coverage' => $t['coverage'], 'permit' => 'no', 'status' => 'live',
                'created_at' => $this->utc($this->now->subYear()->subMonth()), 'updated_at' => $this->utc($this->now->subYear()),
            ]);
            $this->placePhotos($store, 'trail', $t['id'], $t['photos']);
        }
        foreach (C::centres() as $c) {
            DB::table('centres')->insert([
                'id' => $c['id'], 'name' => json_encode($c['name'], JSON_UNESCAPED_UNICODE), 'description' => json_encode($c['desc'], JSON_UNESCAPED_UNICODE),
                'latitude' => $c['lat'], 'longitude' => $c['lng'], 'governorate' => $c['gov'], 'amenities' => json_encode($c['amenities']),
                'price_from_tnd' => $c['from'], 'phone' => $c['phone'], 'link' => null, 'open_months' => json_encode($c['months']), 'status' => 'live',
                'checkin_from' => '14:00', 'checkout_by' => '12:00',
                'rules' => json_encode(['fr' => "Silence après minuit.\nFeux uniquement dans les foyers prévus.\nOn repart en laissant la place propre.", 'ar' => "سكات بعد نصف الليل.\nالنار في البلايص المخصّصة برك.\nخلّي البلاصة نظيفة كيما لقيتها."], JSON_UNESCAPED_UNICODE),
                'activities' => json_encode($c['activities']), 'own_activities' => '[]',
                'created_at' => $this->utc($this->now->subYear()->subMonths(2)), 'updated_at' => $this->utc($this->now->subYear()),
            ]);
            $this->placePhotos($store, 'centre', $c['id'], $c['photos'], 6);
        }
    }

    private function placePhotos(PlacePhotoStore $store, string $kind, string $id, string|array $query, int $count = 4): void
    {
        $bytes = $this->photos->place("{$kind}-{$id}", $query, $count);
        $this->placeBytes["{$kind}:{$id}"] = $bytes;
        foreach ($bytes as $b) {
            try {
                $store->add($kind, $id, $b);
                $this->count('place photos');
            } catch (\Throwable $e) {
                $this->command?->warn("  skipped a photo for {$kind}:{$id}: {$e->getMessage()}");
            }
        }
        if ($bytes === []) {
            $this->command?->warn("  no photo found for {$kind}:{$id}");
        }
    }

    // ---------------------------------------------------------------- people

    /** @return list<array{id: string, first: string, brand: string, weight: int, regions: list<string>}> */
    private function organisers(): array
    {
        $list = [
            ['Yassine', 'Ben Amor', 'male', 'Atlas Nomades', 1, ['jendouba', 'bizerte', 'zaghouan', 'kebili'], 52, self::DEMO_PHONE],
            ['Momen', 'Jaziri', 'male', 'Kroumirie Outdoor', 3, ['jendouba', 'beja'], 16, '+21655000002'],
            ['Salma', 'Haddad', 'female', 'Rando Tunisie', 4, ['zaghouan', 'nabeul', 'kef'], 18, '+21655000003'],
            ['Karim', 'Mejri', 'male', 'Sahara Trek', 5, ['kebili', 'tozeur', 'tataouine'], 12, '+21655000004'],
            ['Ines', 'Belhadj', 'female', 'Les Baroudeuses', 6, ['bizerte', 'jendouba', 'nabeul'], 14, '+21655000005'],
            ['Hamza', 'Toumi', 'male', 'Cap Bon Explorers', 7, ['nabeul', 'bizerte'], 13, '+21655000006'],
            ['Rania', 'Sassi', 'female', 'Nature & Nous', 8, ['siliana', 'kef', 'zaghouan'], 11, '+21655000007'],
            ['Walid', 'Ferchichi', 'male', 'Jbal Club', 9, ['kasserine', 'kef', 'siliana'], 10, '+21655000008'],
        ];
        $out = [];
        foreach ($list as $n => [$first, $last, $gender, $brand, $portrait, $regions, $trips, $phone]) {
            $since = $this->now->subDays(400 + $n * 7);
            $id = $this->user($first, $last, $gender, $since, [
                'phone' => $phone, 'level' => 'expert', 'skills' => ['firstAid', 'navigation', 'tentSetup', 'campfireCooking', 'hiking'],
                'bio' => $n === 0 ? 'Guide de montagne certifié. 8 ans à emmener des groupes dans le nord-ouest et le Sahara.' : 'Organisateur de sorties nature depuis plusieurs années.',
                'car_seats' => 4,
            ]);
            DB::table('organiser_applications')->insert([
                'id' => $this->ulid($since->addDays(2)), 'user_id' => $id, 'name' => $brand, 'regions' => json_encode($regions),
                'experience_years' => 4 + $n % 5, 'public_phone' => $phone, 'status' => 'approved',
                'submitted_at' => $this->utc($since->addDays(2)), 'decided_at' => $this->utc($since->addDays(4)),
                'created_at' => $this->utc($since->addDays(1)), 'updated_at' => $this->utc($since->addDays(4)),
            ]);
            DB::table('organisers')->insert([
                'user_id' => $id, 'certified_at' => $this->utc($since->addDays(4)), 'public_phone' => $phone,
                'created_at' => $this->utc($since->addDays(4)), 'updated_at' => $this->utc($since->addDays(4)),
            ]);
            $out[] = ['id' => $id, 'first' => $first, 'brand' => $brand, 'weight' => $trips, 'regions' => $regions];
        }

        return $out;
    }

    private function campersCreate(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $female = $i % 2 === 1;
            $first = $female ? C::WOMEN[intdiv($i, 2) % count(C::WOMEN)] : C::MEN[intdiv($i, 2) % count(C::MEN)];
            $last = C::LAST[$this->rng->getInt(0, count(C::LAST) - 1)];
            $since = $this->now->subDays($this->rng->getInt(30, 380));
            $id = $this->user($first, $last, $female ? 'female' : 'male', $since, [
                'phone' => sprintf('+2162%07d', 1000 + $i),
                'level' => ['beginner', 'intermediate', 'intermediate', 'expert'][$this->rng->getInt(0, 3)],
                'skills' => Arr::random(['tentSetup', 'fireStarting', 'campfireCooking', 'swimming', 'photography', 'hiking', 'stargazing', 'campfireMusic', 'firstAid'], $this->rng->getInt(0, 4)),
                'bio' => C::BIOS[$this->rng->getInt(0, count(C::BIOS) - 1)],
                'car_seats' => $this->rng->getInt(0, 3) === 0 ? $this->rng->getInt(2, 4) : null,
            ]);
            $this->campers[] = $id;
        }
    }

    private function user(string $first, string $last, string $gender, CarbonImmutable $since, array $extra): string
    {
        $faces = $gender === 'female' ? C::WOMEN_FACES : C::MEN_FACES;
        $portrait = $faces[$this->faces[$gender]++ % count($faces)];
        $id = $this->ulid($since);
        [$gov, $city] = C::HOMES[$this->rng->getInt(0, count(C::HOMES) - 1)];
        DB::table('users')->insert([
            'id' => $id, 'first_name' => $first, 'last_name' => $last, 'gender' => $gender,
            'birth_date' => $this->now->subYears($this->rng->getInt(20, 42))->subDays($this->rng->getInt(0, 360))->format('Y-m-d'),
            'phone' => $extra['phone'], 'phone_verified_at' => $this->utc($since),
            'email' => null, 'level' => $extra['level'], 'skills' => json_encode($extra['skills']), 'bio' => $extra['bio'],
            'home_governorate' => $gov, 'home_city' => $city, 'car_seats' => $extra['car_seats'],
            'emergency_contact' => Crypt::encryptString(json_encode(['name' => C::WOMEN[$this->rng->getInt(0, 39)], 'phone' => sprintf('+2169%07d', $this->rng->getInt(0, 9999999))])),
            'created_at' => $this->utc($since), 'updated_at' => $this->utc($since),
        ]);
        $jpeg = $this->photos->portrait($gender, $portrait);
        if ($jpeg !== null) {
            $store = app(PhotoStore::class);
            $store->setStatus($store->replace($id, $jpeg)->id, 'verified');
        }
        $this->people[$id] = ['id' => $id, 'first' => $first, 'gender' => $gender, 'since' => $since, 'face' => "{$gender}-{$portrait}"];
        $this->count('users');

        return $id;
    }

    // ---------------------------------------------------------------- trips

    private function tripsFor(array $o, bool $demo): void
    {
        $camping = C::campingTrips();
        $hikes = C::hikes();
        $placesFor = fn (array $keys) => array_values(array_filter($keys, function ($key) use ($o) {
            $p = $this->place($key);

            return $p !== null && in_array($p['governorate'], $o['regions'], true);
        }));
        $campKeys = $placesFor(array_keys($camping)) ?: array_keys($camping);
        $hikeKeys = $placesFor(array_map(fn ($id) => "trail:{$id}", array_keys($hikes))) ?: array_map(fn ($id) => "trail:{$id}", array_keys($hikes));

        // Past: roughly $weight trips over the year, on weekends, fewer in the August heat.
        $weekends = [];
        for ($w = 51; $w >= 1; $w--) {
            $sat = $this->now->subWeeks($w)->startOfWeek()->addDays(5);
            $month = (int) $sat->format('n');
            $chance = $o['weight'] / 52 * (in_array($month, [7, 8], true) ? 0.5 : (in_array($month, [4, 5, 10], true) ? 1.3 : 1));
            if ($this->rng->getInt(0, 1000) / 1000 < $chance) {
                $weekends[] = $sat;
            }
        }
        foreach ($weekends as $sat) {
            $this->trip($o, $sat, $this->pick($campKeys, $hikeKeys, $sat), past: true, demo: $demo);
        }

        // Ahead: the demo organiser fills the next five weekends; the others one or two.
        $ahead = $demo ? [1, 2, 3, 4, 5] : Arr::random([1, 2, 3, 4], $this->rng->getInt(1, 2));
        foreach ((array) $ahead as $i => $w) {
            $sat = $this->now->startOfWeek()->addDays(5)->addWeeks($w - 1);
            if ($sat->lessThan($this->now->addDays(2))) {
                $sat = $sat->addWeek();
            }
            $this->trip($o, $sat, $this->pick($campKeys, $hikeKeys, $sat), past: false, demo: $demo, fill: $demo ? [0.7, 0.45, 0.25, 0.1, 0.0][$i] : 0.3);
        }
    }

    private function pick(array $campKeys, array $hikeKeys, CarbonImmutable $sat): string
    {
        $month = (int) $sat->format('n');
        $desert = in_array($month, [10, 11, 12, 1, 2, 3, 4], true);
        $beach = in_array($month, [5, 6, 7, 8, 9], true);
        $ok = array_values(array_filter($campKeys, function ($k) use ($desert, $beach) {
            $p = $this->place($k);
            $south = in_array($p['governorate'], ['kebili', 'tozeur', 'tataouine'], true);
            $sea = in_array(explode(':', $k)[1], ['tabarka', 'cap-serrat', 'sidi-mechreg', 'rass-angela', 'el-haouaria', 'pins-de-tabarka'], true);

            return (! $south || $desert) && (! $sea || $beach);
        })) ?: $campKeys;

        return $this->rng->getInt(0, 9) < 6 ? $ok[$this->rng->getInt(0, count($ok) - 1)] : $hikeKeys[$this->rng->getInt(0, count($hikeKeys) - 1)];
    }

    private function trip(array $o, CarbonImmutable $sat, string $key, bool $past, bool $demo, float $fill = 1.0, ?string $kind = null): void
    {
        [$placeKind, $placeId] = explode(':', $key);
        $kind ??= $placeKind === 'trail' ? 'hike_pro' : 'camping';
        [$title, $desc] = $placeKind === 'trail' ? C::hikes()[$placeId] : C::campingTrips()[$key];
        $place = $this->place($key);
        if ($kind === 'camping') {
            $twoNights = $this->rng->getInt(0, 2) === 0;
            $start = ($twoNights ? $sat->subDay()->setTime(18, 0) : $sat->setTime(7, 30));
            $end = $sat->addDay()->setTime(17, 0);
            $seats = [12, 14, 15, 16, 18, 20][$this->rng->getInt(0, 5)];
            $price = $kind === 'camping' ? [90, 110, 120, 135, 150, 180][$this->rng->getInt(0, 5)] : null;
            if (in_array($place['governorate'], ['kebili', 'tozeur', 'tataouine'], true)) {
                $start = $sat->subDay()->setTime(20, 0);
                $price += 120;
            }
        } else {
            $day = $this->rng->getInt(0, 1) === 0 ? $sat : $sat->addDay();
            $start = $day->setTime(7, 0);
            $end = $day->setTime(18, 0);
            $seats = [15, 18, 20, 25][$this->rng->getInt(0, 3)];
            $price = $kind === 'hike_pro' ? [35, 40, 45, 50, 60][$this->rng->getInt(0, 4)] : null;
        }
        $created = $start->subDays($this->rng->getInt(14, 30))->setTime($this->rng->getInt(9, 22), $this->rng->getInt(0, 59));
        $tripId = $this->ulid($created);
        DB::table('trips')->insert([
            'id' => $tripId, 'organiser_id' => $o['id'], 'kind' => $kind, 'title' => $title, 'description' => $desc,
            'destination_kind' => $placeKind, 'destination_id' => $placeId,
            'destination' => json_encode(Arr::only($place, ['name', 'governorate', 'latitude', 'longitude', 'cover']), JSON_UNESCAPED_UNICODE),
            'meetup_url' => 'https://maps.app.goo.gl/'.Str::random(17), 'meetup_at' => $this->utc($start->subMinutes(30)),
            'starts_at' => $this->utc($start), 'ends_at' => $this->utc($end), 'seats' => $seats, 'price_tnd' => $price,
            'women_only' => $o['first'] === 'Ines', 'status' => $past ? 'finished' : 'published',
            'created_at' => $this->utc($created), 'updated_at' => $this->utc($past ? $end : $created), 'reminded_at' => $past ? $this->utc($start->subDay()) : null,
        ]);
        $this->count($past ? 'past trips' : 'upcoming trips');
        $trip = ['id' => $tripId, 'kind' => $kind, 'title' => $title, 'start' => $start, 'end' => $end, 'price' => $price, 'key' => $key, 'women' => $o['first'] === 'Ines'];

        // Fill the seats with requests: mostly solo, some parties of 2–4. Never the same face twice on a trip.
        $this->tripFaces = [];
        for ($d = $start->startOfDay(); $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            $this->busy[$o['id']][] = $d->format('Y-m-d'); // a community host never asks to join their own hike
        }
        $target = $past ? (int) round($seats * $this->rng->getInt(65, 100) / 100) : (int) round($seats * $fill);
        $taken = 0;
        while ($taken < $target) {
            $size = $this->rng->getInt(0, 6) === 0 ? $this->rng->getInt(2, 4) : 1;
            $size = min($size, $target - $taken);
            $group = $this->freeCampers($start, $end, $size, $trip['women']);
            if ($group === []) {
                break;
            }
            $taken += count($group);
            $this->request($o, $trip, $group, $past ? 'joined' : ($taken <= $target * 0.6 ? 'accepted' : 'pending'), $demo);
        }
        // A few that didn't go: declined, withdrawn or lapsed.
        foreach (range(1, $this->rng->getInt(0, 3)) as $_) {
            if ($group = $this->freeCampers($start, $end, 1, $trip['women'], mark: false)) {
                $this->request($o, $trip, $group, $past ? Arr::random(['declined', 'withdrawn', 'lapsed']) : 'pending', $demo);
            }
        }
    }

    /** @param list<string> $group leader first */
    private function request(array $o, array $trip, array $group, string $status, bool $demo): void
    {
        $leader = $group[0];
        $start = $trip['start'];
        $asked = $start->subDays($this->rng->getInt(2, 13))->setTime($this->rng->getInt(8, 23), $this->rng->getInt(0, 59));
        if (! $trip['start']->isPast() && $asked->isFuture()) {
            $asked = $this->now->subHours($this->rng->getInt(1, 72));
        }
        $accepted = in_array($status, ['accepted', 'joined'], true) ? $asked->addMinutes($this->rng->getInt(15, 600)) : null;
        $joined = $status === 'joined' ? $start->subMinutes($this->rng->getInt(0, 25)) : null;
        $ended = match ($status) {
            'declined' => $asked->addHours($this->rng->getInt(1, 20)),
            'withdrawn' => $asked->addDays($this->rng->getInt(1, 3)),
            'lapsed' => $start,
            default => null,
        };
        $requestId = $this->ulid($asked);
        $partyId = null;
        if (count($group) > 1) {
            $partyId = $this->ulid($asked->subHours(6));
            DB::table('parties')->insert([
                'id' => $partyId, 'leader_id' => $leader, 'state' => $status === 'joined' ? 'over' : ($accepted ? 'asking' : 'asking'),
                'request_id' => $requestId, 'last_activity_at' => $this->utc($joined ?? $asked),
                'created_at' => $this->utc($asked->subHours(6)), 'updated_at' => $this->utc($joined ?? $asked),
            ]);
            foreach (array_slice($group, 1) as $m) {
                DB::table('party_members')->insert([
                    'id' => $this->ulid($asked->subHours(5)), 'party_id' => $partyId, 'user_id' => $m, 'state' => 'in',
                    'invited_at' => $this->utc($asked->subHours(6)), 'answered_at' => $this->utc($asked->subHours(4)),
                    'created_at' => $this->utc($asked->subHours(6)), 'updated_at' => $this->utc($asked->subHours(4)),
                ]);
            }
        }
        $note = C::NOTES[$this->rng->getInt(0, count(C::NOTES) - 1)];
        DB::table('trip_requests')->insert([
            'id' => $requestId, 'trip_id' => $trip['id'], 'leader_id' => $leader, 'note' => $note, 'status' => $status,
            'code_secret' => $accepted ? Crypt::encryptString(base64_encode(random_bytes(32))) : null,
            'accepted_at' => $this->utc($accepted), 'joined_at' => $this->utc($joined), 'ended_at' => $this->utc($ended),
            'ended_by' => match ($status) {
                'declined' => 'organiser', 'withdrawn' => 'camper', 'lapsed' => 'system', default => null
            },
            'withdrawn_from' => $status === 'withdrawn' ? 'pending' : null, 'party_id' => $partyId,
            'created_at' => $this->utc($asked), 'updated_at' => $this->utc($joined ?? $ended ?? $accepted ?? $asked),
        ]);
        foreach ($group as $m) {
            DB::table('trip_request_members')->insert(['request_id' => $requestId, 'user_id' => $m, 'scanned_at' => $this->utc($joined)]);
        }
        $this->count('requests');

        // The conversation.
        $convId = $this->ulid($asked);
        $closes = in_array($status, ['declined', 'withdrawn', 'lapsed'], true) ? $ended : $trip['end']->addDays(7);
        DB::table('conversations')->insert([
            'id' => $convId, 'request_id' => $requestId, 'trip_id' => $trip['id'], 'camper_id' => $leader, 'organiser_id' => $o['id'],
            'trip_title' => Str::limit($trip['title'], 117), 'trip_kind' => $trip['kind'], 'trip_starts_at' => $this->utc($start),
            'closes_at' => $this->utc($closes), 'created_at' => $this->utc($asked), 'updated_at' => $this->utc($asked),
        ]);
        foreach (array_slice($group, 1) as $m) {
            DB::table('conversation_readers')->insert(['conversation_id' => $convId, 'user_id' => $m]);
        }
        $lname = $this->people[$leader]['first'];
        $t = $asked;
        $this->system($convId, $t, count($group) > 1 ? 'asked' : 'asked', ['name' => $lname] + (count($group) > 1 ? ['count' => count($group)] : []), $leader);
        if ($note !== null) {
            $this->text($convId, $t = $t->addSeconds(2), $leader, $note);
        }
        if ($this->rng->getInt(0, 9) < 6) {
            [$q, $a] = C::CHAT[$this->rng->getInt(0, count(C::CHAT) - 1)];
            $this->text($convId, $t = $t->addMinutes($this->rng->getInt(2, 90)), $leader, $q);
            if ($accepted !== null || $status === 'pending' && $this->rng->getInt(0, 1)) {
                $this->text($convId, $t = $t->addMinutes($this->rng->getInt(5, 120)), $o['id'], $a);
            }
        }
        if ($accepted !== null) {
            $this->system($convId, $accepted->max($t->addMinute()), 'accepted', ['name' => $o['first']], $o['id']);
            $t = $accepted->max($t->addMinute());
        } elseif ($ended !== null) {
            $key = $status === 'lapsed' ? 'lapsed' : $status;
            $this->system($convId, $t = $ended->max($t->addMinute()), $key, $status === 'lapsed' ? [] : ['name' => $status === 'declined' ? $o['first'] : $lname], match ($status) {
                'declined' => $o['id'], 'withdrawn' => $leader, default => null
            });
        }
        if ($joined !== null) {
            $this->system($convId, $t = $joined, 'scanned', ['name' => $lname], $leader);
            if ($this->rng->getInt(0, 9) < 4) {
                $this->text($convId, $t = $trip['end']->addHours($this->rng->getInt(2, 30)), $leader, C::AFTER[$this->rng->getInt(0, count(C::AFTER) - 1)]);
                if ($this->rng->getInt(0, 1)) {
                    $this->text($convId, $t = $t->addMinutes($this->rng->getInt(10, 300)), $o['id'], 'Merci à toi ! À très vite 🙏');
                }
            }
        }
        $last = DB::table('messages')->where('conversation_id', $convId)->orderByDesc('id')->value('id');
        DB::table('conversations')->where('id', $convId)->update(['last_message_at' => $this->utc($t), 'updated_at' => $this->utc($t)]);
        // Everyone has read everything, except the newest messages to the demo organiser.
        $unread = $demo && ! $trip['start']->isPast() && in_array($status, ['pending', 'accepted'], true) && $this->rng->getInt(0, 2) === 0;
        foreach (array_merge($group, [$o['id']]) as $reader) {
            DB::table('conversation_reads')->insert(['conversation_id' => $convId, 'user_id' => $reader, 'last_read_id' => $reader === $o['id'] && $unread ? null : $last]);
        }

        if ($joined === null) {
            return;
        }
        // Money, friends and reviews for everyone who was scanned.
        foreach ($group as $m) {
            $this->review($o['id'], $trip, $m);
        }
        if (count($group) > 1) {
            $place = $this->place($trip['key'])['name'];
            foreach ($group as $a) {
                foreach ($group as $b) {
                    if ($a !== $b) {
                        DB::table('friendships')->insertOrIgnore(['user_id' => $a, 'friend_id' => $b, 'reason' => json_encode(['kind' => 'trip', 'place' => $place], JSON_UNESCAPED_UNICODE), 'created_at' => $this->utc($joined)]);
                    }
                }
            }
        }
    }

    private function review(?string $organiserId, array $trip, string $userId, ?string $bookingId = null): void
    {
        [$placeKind, $placeId] = explode(':', $trip['key']);
        $invite = $trip['end']->addDay()->setTime(9, 0);
        if ($invite->isFuture()) {
            return;
        }
        if ($bookingId === null) {
            DB::table('review_invites')->insert(['trip_id' => $trip['id'], 'user_id' => $userId, 'sent_at' => $this->utc($invite)]);
        }
        if ($this->rng->getInt(0, 99) >= 55) {
            return;
        }
        $at = $invite->addMinutes($this->rng->getInt(5, 60 * 60));
        $reviewId = $this->ulid($at);
        $versionId = $this->ulid($at);
        $stars = fn () => [5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 4, 4, 4, 4, 4, 3][$this->rng->getInt(0, 19)];
        $oStars = $organiserId === null ? null : $stars();
        $oText = $oStars === null ? null : ($oStars === 3 ? C::ORGANISER_MEH[$this->rng->getInt(0, 1)] : C::ORGANISER_REVIEWS[$this->rng->getInt(0, count(C::ORGANISER_REVIEWS) - 1)]);
        $pStars = $this->rng->getInt(0, 9) < 8 ? $stars() : null;
        $bank = $bookingId === null ? C::PLACE_REVIEWS : C::STAY_REVIEWS;
        $pText = $pStars === null ? null : $bank[$this->rng->getInt(0, count($bank) - 1)];
        $photos = [];
        if ($pStars !== null && $this->rng->getInt(0, 4) === 0 && ($bytes = $this->placeBytes[$trip['key']] ?? []) !== []) {
            $store = app(ReviewPhotoStore::class);
            foreach (Arr::random($bytes, min(count($bytes), $this->rng->getInt(1, 2))) as $b) {
                $hash = $store->store($b);
                $store->publish($hash);
                $photos[] = $hash;
            }
        }
        DB::table('reviews')->insert([
            'id' => $reviewId, 'trip_id' => $bookingId === null ? $trip['id'] : null, 'booking_id' => $bookingId, 'user_id' => $userId,
            'organiser_id' => $organiserId, 'place_kind' => $placeKind, 'place_id' => $placeId,
            'live_version_id' => $versionId, 'latest_version_id' => $versionId,
            'created_at' => $this->utc($at), 'updated_at' => $this->utc($at->addHours(5)),
        ]);
        DB::table('review_versions')->insert([
            'id' => $versionId, 'review_id' => $reviewId, 'organiser_stars' => $oStars, 'organiser_text' => $oText,
            'place_stars' => $pStars, 'place_text' => $pText, 'photos' => json_encode($photos), 'status' => 'approved',
            'decided_at' => $this->utc($at->addHours($this->rng->getInt(1, 10))), 'created_at' => $this->utc($at),
        ]);
        $this->count('reviews');
    }

    private function communityHikes(): void
    {
        foreach (array_slice(array_keys(C::hikes()), 0, 3) as $i => $trailId) {
            $host = $this->campers[$i * 7];
            $o = ['id' => $host, 'first' => $this->people[$host]['first'], 'regions' => []];
            $this->trip($o, $this->now->startOfWeek()->addDays(5)->addWeeks($i + 1), "trail:{$trailId}", past: false, demo: false, fill: 0.3, kind: 'hike_community');
        }
    }

    private function friends(string $demoId): void
    {
        // The demo organiser's Crew: campers who came often, plus two incoming requests.
        $regulars = DB::table('trip_request_members')
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->join('trips', 'trips.id', '=', 'trip_requests.trip_id')
            ->where('trips.organiser_id', $demoId)->whereNotNull('trip_request_members.scanned_at')
            ->groupBy('trip_request_members.user_id')->orderByRaw('count(*) desc')
            ->limit(22)->pluck('trip_request_members.user_id');
        foreach ($regulars as $i => $friend) {
            $at = $this->now->subDays($this->rng->getInt(10, 300));
            $reason = $i % 3 === 0 ? ['kind' => 'added'] : ['kind' => 'trip', 'place' => ['ar' => 'عين دراهم', 'fr' => 'Aïn Draham', 'en' => 'Ain Draham']];
            foreach ([[$demoId, $friend], [$friend, $demoId]] as [$a, $b]) {
                DB::table('friendships')->insertOrIgnore(['user_id' => $a, 'friend_id' => $b, 'reason' => json_encode($reason, JSON_UNESCAPED_UNICODE), 'created_at' => $this->utc($at)]);
            }
        }
        foreach (array_slice(array_diff($this->campers, $regulars->all()), 0, 2) as $from) {
            DB::table('friend_requests')->insert(['id' => $this->ulid($this->now->subHours($this->rng->getInt(2, 40))), 'from_id' => $from, 'to_id' => $demoId, 'state' => 'pending', 'created_at' => $this->utc($this->now->subHours($this->rng->getInt(2, 40)))]);
        }
        $this->count('friends of the demo', $regulars->count());
    }

    // ---------------------------------------------------------------- centres

    private function centresAndStays(): void
    {
        $managers = [['Hedi', 'Gharbi', 'male'], ['Olfa', 'Ayari', 'female'], ['Slim', 'Zouari', 'male'], ['Mabrouk', 'Laabidi', 'male'], ['Nesrine', 'Kefi', 'female'], ['Lassaad', 'Hamdi', 'male']];
        foreach (C::centres() as $i => $c) {
            [$first, $last, $gender] = $managers[$i];
            $since = $this->now->subDays(390);
            $manager = $this->user($first, $last, $gender, $since, ['phone' => sprintf('+2165600000%d', $i + 1), 'level' => null, 'skills' => [], 'bio' => null, 'car_seats' => null]);
            DB::table('centre_members')->insert(['centre_id' => $c['id'], 'user_id' => $manager, 'role' => 'owner', 'created_at' => $this->utc($since), 'updated_at' => $this->utc($since)]);

            $options = [
                ['Emplacement tente', 'Votre tente, accès douches et sanitaires', 'person', null, max(15, $c['from'] - 10), 30],
                ['Tente équipée', 'Tente montée, matelas et couvertures', 'unit', 4, $c['from'] * 3, 8],
            ];
            if ($c['id'] === 'gite-chenes-lieges' || $c['id'] === 'campement-oasis-ghilane') {
                $options[] = ['Chalet / tente berbère', 'Lits faits, petit-déjeuner compris', 'unit', 6, $c['from'] * 5, 3];
            }
            $optionRows = [];
            foreach ($options as $pos => [$name, $included, $unit, $cap, $price, $alloc]) {
                $id = $this->ulid($since);
                DB::table('stay_options')->insert([
                    'id' => $id, 'centre_id' => $c['id'], 'name' => json_encode(['fr' => $name]), 'included' => json_encode(['fr' => $included]),
                    'unit' => $unit, 'capacity' => $cap, 'price_tnd' => $price, 'default_allocation' => $alloc,
                    'breakfast_included' => $pos === 2, 'position' => $pos, 'created_at' => $this->utc($since), 'updated_at' => $this->utc($since),
                ]);
                $optionRows[] = compact('id', 'name', 'unit', 'cap', 'price');
            }
            $extras = [];
            foreach ([['Dîner au feu de bois', 25, 'night', null], ['Location sac de couchage', 10, 'stay', 20], ['Sortie kayak', 30, 'stay', 8], ['Bois pour le feu', null, 'night', null]] as $pos => [$name, $price, $per, $stock]) {
                $id = $this->ulid($since);
                DB::table('centre_extras')->insert(['id' => $id, 'centre_id' => $c['id'], 'name' => json_encode(['fr' => $name]), 'price_tnd' => $price, 'per' => $per, 'stock' => $stock, 'position' => $pos, 'created_at' => $this->utc($since), 'updated_at' => $this->utc($since)]);
                $extras[] = compact('id', 'name', 'price', 'per', 'stock');
            }

            // About one stay a week in the open months, a few ahead.
            for ($w = 50; $w >= -4; $w--) {
                $sat = $this->now->subWeeks($w)->startOfWeek()->addDays(5);
                if (! in_array((int) $sat->format('n'), $c['months'], true) || $this->rng->getInt(0, 9) < 3) {
                    continue;
                }
                foreach (range(1, $this->rng->getInt(1, 3)) as $_) {
                    $this->stay($c, $manager, $optionRows, $extras, $sat->subDays($this->rng->getInt(0, 1)));
                }
            }
        }
    }

    private function stay(array $c, string $manager, array $options, array $extras, CarbonImmutable $checkIn): void
    {
        $nights = $this->rng->getInt(0, 3) === 0 ? 2 : 1;
        $people = $this->rng->getInt(2, 6);
        $in = $checkIn->setTime(14, 0);
        $out = $checkIn->addDays($nights)->setTime(12, 0);
        $this->tripFaces = [];
        $group = $this->freeCampers($in, $out, 1, false);
        if ($group === []) {
            return;
        }
        $leader = $group[0];
        $past = $out->isPast();
        $asked = $in->subDays($this->rng->getInt(2, 20))->setTime($this->rng->getInt(8, 22), $this->rng->getInt(0, 59));
        if ($asked->isFuture()) {
            $asked = $this->now->subHours($this->rng->getInt(1, 48));
        }
        $status = $past ? ($this->rng->getInt(0, 9) < 8 ? 'joined' : Arr::random(['declined', 'withdrawn', 'lapsed'])) : ($this->rng->getInt(0, 1) ? 'accepted' : 'pending');
        $accepted = in_array($status, ['accepted', 'joined'], true) ? $asked->addMinutes($this->rng->getInt(20, 720)) : null;
        $joined = $status === 'joined' ? $in->addMinutes($this->rng->getInt(0, 300)) : null;
        $ended = match ($status) {
            'declined' => $asked->addHours(3), 'withdrawn' => $asked->addDay(), 'lapsed' => $checkIn->setTime(23, 59), default => null
        };

        $option = $people > 3 || $this->rng->getInt(0, 1) ? $options[$this->rng->getInt(1, count($options) - 1)] : $options[0];
        $qty = $option['unit'] === 'unit' ? (int) ceil($people / $option['cap']) : $people;
        $bookingId = $this->ulid($asked);
        $total = $option['price'] * $qty * $nights;
        $chosen = [];
        if ($this->rng->getInt(0, 1)) {
            $chosen[] = [$extras[0], $people];
        }
        if ($this->rng->getInt(0, 3) === 0) {
            $chosen[] = [$extras[2], min(2, $people)];
        }
        foreach ($chosen as [$e, $q]) {
            $total += $e['price'] * $q * ($e['per'] === 'night' ? $nights : 1);
        }
        DB::table('bookings')->insert([
            'id' => $bookingId, 'centre_id' => $c['id'], 'leader_id' => $leader, 'check_in' => $checkIn->format('Y-m-d'), 'nights' => $nights,
            'people' => $people, 'note' => C::STAY_NOTES[$this->rng->getInt(0, count(C::STAY_NOTES) - 1)], 'status' => $status,
            'withdrawn_from' => $status === 'withdrawn' ? 'pending' : null, 'after_changes' => false,
            'total_tnd' => $accepted ? $total : null, 'code_secret' => $accepted ? Crypt::encryptString(base64_encode(random_bytes(32))) : null,
            'accepted_at' => $this->utc($accepted), 'joined_at' => $this->utc($joined), 'ended_at' => $this->utc($ended),
            'ended_by' => match ($status) {
                'declined' => 'centre', 'withdrawn' => 'camper', 'lapsed' => 'system', default => null
            },
            'reminded_at' => null, 'created_at' => $this->utc($asked), 'updated_at' => $this->utc($joined ?? $ended ?? $accepted ?? $asked),
        ]);
        DB::table('booking_lines')->insert(['booking_id' => $bookingId, 'option_id' => $option['id'], 'name' => json_encode(['fr' => $option['name']]), 'unit' => $option['unit'], 'capacity' => $option['cap'], 'price_tnd' => $option['price'], 'quantity' => $qty, 'asked_quantity' => $qty]);
        foreach ($chosen as [$e, $q]) {
            DB::table('booking_extras')->insert(['booking_id' => $bookingId, 'extra_id' => $e['id'], 'name' => json_encode(['fr' => $e['name']]), 'per' => $e['per'], 'price_tnd' => $e['price'], 'quantity' => $q, 'asked_quantity' => $q, 'limited' => $e['stock'] !== null]);
        }
        DB::table('booking_members')->insert(['booking_id' => $bookingId, 'user_id' => $leader, 'scanned_at' => $this->utc($joined)]);
        $this->count($past ? 'past stays' : 'upcoming stays');

        $convId = $this->ulid($asked);
        DB::table('conversations')->insert([
            'id' => $convId, 'booking_id' => $bookingId, 'camper_id' => $leader, 'organiser_id' => $manager,
            'trip_title' => Str::limit($c['name']['fr'], 117), 'trip_kind' => 'stay', 'trip_starts_at' => $this->utc($in),
            'closes_at' => $this->utc($ended ?? $out->addDays(7)), 'created_at' => $this->utc($asked), 'updated_at' => $this->utc($asked),
        ]);
        $lname = $this->people[$leader]['first'];
        $mname = $this->people[$manager]['first'];
        $t = $asked;
        $this->system($convId, $t, 'asked', ['name' => $lname], $leader);
        if ($this->rng->getInt(0, 1)) {
            [$q, $a] = C::STAY_CHAT[$this->rng->getInt(0, count(C::STAY_CHAT) - 1)];
            $this->text($convId, $t = $t->addMinutes($this->rng->getInt(1, 60)), $leader, $q);
            $this->text($convId, $t = $t->addMinutes($this->rng->getInt(5, 180)), $manager, $a);
        }
        if ($accepted) {
            $this->system($convId, $t = $accepted->max($t->addMinute()), 'accepted', ['name' => $mname], $manager);
        } elseif ($ended) {
            $this->system($convId, $t = $ended->max($t->addMinute()), $status, $status === 'lapsed' ? [] : ['name' => $status === 'declined' ? $mname : $lname], null);
        }
        if ($joined) {
            $this->system($convId, $t = $joined, 'scanned', ['name' => $lname], $leader);
        }
        $last = DB::table('messages')->where('conversation_id', $convId)->orderByDesc('id')->value('id');
        DB::table('conversations')->where('id', $convId)->update(['last_message_at' => $this->utc($t)]);
        foreach ([$leader, $manager] as $reader) {
            DB::table('conversation_reads')->insert(['conversation_id' => $convId, 'user_id' => $reader, 'last_read_id' => $last]);
        }
        if ($joined) {
            $this->review(null, ['id' => null, 'key' => "centre:{$c['id']}", 'end' => $out], $leader, $bookingId);
        }
    }

    // ---------------------------------------------------------------- money, counters, ratings

    /**
     * Credits (replaced the monthly commission): every organiser had the trial, then bought a
     * pack by transfer that the team accepted; each upcoming trip has spent its cost. Centres
     * hold a year's subscription.
     */
    private function credits(): void
    {
        $receipts = app(ReceiptPhotoStore::class);
        $ledger = app(CreditLedger::class);
        $pack = DB::table('credit_packs')->where('active', true)->orderByDesc('credits')->first();
        foreach (DB::table('organisers')->get() as $org) {
            $certified = CarbonImmutable::parse($org->certified_at, 'UTC');
            $ledger->grant($org->user_id, 10, 'trial', null, null, null, null);
            DB::table('organisers')->where('user_id', $org->user_id)->update(['trial_granted_at' => $this->utc($certified)]);
            if ($pack !== null) {
                $paid = $this->now->subDays($this->rng->getInt(5, 40))->setTime($this->rng->getInt(9, 20), $this->rng->getInt(0, 59));
                $paymentId = $this->ulid($paid);
                DB::table('billing_payments')->insert([
                    'id' => $paymentId, 'organiser_id' => $org->user_id, 'kind' => 'credits', 'pack_id' => $pack->id, 'credits' => $pack->credits,
                    'price_millimes' => $pack->price_millimes, 'reference' => 'NMW-'.strtoupper(substr($org->user_id, -6)),
                    'receipt_hash' => $receipts->store($this->receipt($pack->price_millimes, $paid)), 'status' => 'accepted',
                    'decided_at' => $this->utc($paid->addHours(4)), 'created_at' => $this->utc($paid), 'updated_at' => $this->utc($paid->addHours(4)),
                ]);
                $ledger->grant($org->user_id, $pack->credits, 'purchase', $paid->addMonths(12), null, null, $paymentId);
                $this->count('credit purchases');
            }
            foreach (DB::table('trips')->where('organiser_id', $org->user_id)->where('status', 'published')->get() as $trip) {
                $cost = app(TripCost::class)->quote(CarbonImmutable::parse($trip->starts_at, 'UTC'), CarbonImmutable::parse($trip->ends_at, 'UTC'))['credits'];
                if ($ledger->balance($org->user_id) >= $cost) {
                    $ledger->spend($org->user_id, $trip->id, $cost, $trip->title);
                    DB::table('trips')->where('id', $trip->id)->update(['credits_spent' => $cost]);
                }
            }
        }
        foreach (DB::table('centre_members')->pluck('centre_id') as $centreId) {
            DB::table('centre_subscriptions')->insert(['centre_id' => $centreId, 'until' => $this->now->addYear()->format('Y-m-d'), 'created_at' => $this->utc($this->now), 'updated_at' => $this->utc($this->now)]);
        }
    }

    /** A plain bank-transfer slip, drawn: a stand-in for the photo an organiser takes. */
    private function receipt(int $millimes, CarbonImmutable $at): string
    {
        $img = imagecreatetruecolor(900, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 246, 244, 238));
        $ink = imagecolorallocate($img, 40, 40, 40);
        $lines = ['ORDRE DE VIREMENT', '', 'Date : '.$at->format('d/m/Y H:i'), 'Beneficiaire : Nemchiw SARL', 'RIB : 08 006 0123456789012 34',
            'Montant : '.number_format($millimes / 1000, 3, ',', ' ').' TND', '', 'Operation effectuee', 'Ref. '.strtoupper(Str::random(10))];
        foreach ($lines as $i => $line) {
            imagestring($img, 5, 80, 120 + $i * 60, $line, $ink);
        }
        ob_start();
        imagejpeg($img, null, 85);

        return (string) ob_get_clean();
    }

    private function counters(): void
    {
        foreach (DB::table('organisers')->pluck('user_id') as $id) {
            DB::table('organisers')->where('user_id', $id)->update([
                'trips_run' => DB::table('trips')->where('organiser_id', $id)->where('status', 'finished')->count(),
                'campers_joined' => DB::table('trip_request_members')->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
                    ->join('trips', 'trips.id', '=', 'trip_requests.trip_id')->where('trips.organiser_id', $id)->whereNotNull('scanned_at')->count(),
            ]);
        }
    }

    private function ratings(): void
    {
        $recount = app(Recount::class);
        foreach (DB::table('organisers')->pluck('user_id') as $id) {
            $recount->subject('organiser', $id);
        }
        foreach (['spot' => 'spots', 'trail' => 'trails', 'centre' => 'centres'] as $kind => $table) {
            foreach (DB::table($table)->pluck('id') as $id) {
                $recount->subject($kind, $id);
            }
        }
    }

    // ---------------------------------------------------------------- helpers

    /** @return list<string> up to $size campers free on those days */
    private function freeCampers(CarbonImmutable $start, CarbonImmutable $end, int $size, bool $womenOnly, bool $mark = true): array
    {
        $days = [];
        for ($d = $start->startOfDay(); $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }
        $pool = $this->rng->shuffleArray($this->campers);
        $out = [];
        foreach ($pool as $id) {
            if ($womenOnly && $this->people[$id]['gender'] !== 'female') {
                continue;
            }
            if (array_intersect($days, $this->busy[$id] ?? []) !== [] || $this->people[$id]['since']->greaterThan($start->subDays(3)) || in_array($this->people[$id]['face'], $this->tripFaces, true)) {
                continue;
            }
            $out[] = $id;
            $this->tripFaces[] = $this->people[$id]['face'];
            if (count($out) === $size) {
                break;
            }
        }
        if ($mark) {
            foreach ($out as $id) {
                $this->busy[$id] = array_merge($this->busy[$id] ?? [], $days);
            }
        }

        return $out;
    }

    private function place(string $key): ?array
    {
        static $cache = [];
        [$kind, $id] = explode(':', $key);

        return $cache[$key] ??= app(PlaceDirectory::class)->find($kind, $id);
    }

    private function system(string $conv, CarbonImmutable $at, string $key, array $params, ?string $actor): void
    {
        DB::table('messages')->insert(['id' => $this->ulid($at), 'conversation_id' => $conv, 'actor_id' => $actor, 'kind' => 'system', 'system_key' => $key, 'system_params' => json_encode($params, JSON_UNESCAPED_UNICODE), 'created_at' => $this->utc($at)]);
        $this->count('messages');
    }

    private function text(string $conv, CarbonImmutable $at, string $sender, string $body): void
    {
        DB::table('messages')->insert(['id' => $this->ulid($at), 'conversation_id' => $conv, 'sender_id' => $sender, 'client_id' => (string) Str::uuid(), 'kind' => 'text', 'body' => $body, 'created_at' => $this->utc($at)]);
        $this->count('messages');
    }

    /** A lowercase ULID whose time part is $at, so ids sort like the timeline. */
    private function ulid(CarbonImmutable $at): string
    {
        return strtolower((string) Str::ulid($at));
    }

    private function utc(?CarbonImmutable $at): ?string
    {
        return $at?->utc()->format('Y-m-d H:i:s');
    }

    private function count(string $key, int $by = 1): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $by;
    }
}
