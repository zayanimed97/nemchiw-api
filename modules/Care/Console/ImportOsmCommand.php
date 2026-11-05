<?php

namespace Modules\Care\Console;

use Illuminate\Console\Command;
use Modules\Care\Models\Facility;

/**
 * Seeds facilities from an Overpass JSON export (amenity hospital/clinic/doctors, healthcare centre,
 * fire_station in Tunisia). Upserts by OpenStreetMap ref; a place the team checked is left as it is.
 */
final class ImportOsmCommand extends Command
{
    protected $signature = 'care:import-osm {file : Overpass JSON export}';

    protected $description = 'Import hospitals, health centres and civil protection from OpenStreetMap';

    private const HEALTH_CENTRE = '/santé de base|sante de base|\bCSB\b|مركز الصحة|مركز صحة|الصحة الأساسية|مستوصف|dispensaire/iu';

    private const CIVIL_PROTECTION = '/protection civile|الحماية المدنية/iu';

    private const NOT_CARE = '/\bSAMU\b|diagnosti|cabinet/iu';

    public function handle(): int
    {
        $elements = json_decode((string) file_get_contents((string) $this->argument('file')), true)['elements'] ?? [];
        $imported = 0;
        foreach ($elements as $el) {
            $tags = $el['tags'] ?? [];
            $names = ['ar' => $tags['name:ar'] ?? null, 'fr' => $tags['name:fr'] ?? null, 'en' => $tags['name:en'] ?? null];
            $any = $tags['name'] ?? null;
            $label = implode(' ', array_filter([...$names, $any]));
            $kind = $this->kindOf($tags, $label);
            $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
            $lon = $el['lon'] ?? $el['center']['lon'] ?? null;
            if ($kind === null || $lat === null || $lon === null) {
                continue;
            }
            if ($any !== null && ! in_array($any, $names, true)) {
                $slot = preg_match('/\p{Arabic}/u', $any) ? 'ar' : 'fr';
                $names[$slot] ??= $any;
            }
            $ref = $el['type'].'/'.$el['id'];
            $existing = Facility::withTrashed()->where('osm_ref', $ref)->first();
            if ($existing?->checked_at !== null) {
                continue;
            }
            Facility::withTrashed()->updateOrCreate(['osm_ref' => $ref], [
                'name_ar' => $names['ar'], 'name_fr' => $names['fr'], 'name_en' => $names['en'], 'kind' => $kind,
                'latitude' => $lat, 'longitude' => $lon, 'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
                'source' => 'osm',
            ]);
            $imported++;
        }
        $this->info("{$imported} facilities imported.");

        return self::SUCCESS;
    }

    /** @param  array<string, string>  $tags */
    private function kindOf(array $tags, string $label): ?string
    {
        $amenity = $tags['amenity'] ?? null;
        if ($amenity === 'fire_station') {
            return preg_match(self::CIVIL_PROTECTION, $label) ? 'civil_protection' : null;
        }
        if ($label === '' || $amenity === 'doctors' || preg_match(self::NOT_CARE, $label)) {
            return null;
        }
        if ($amenity === 'hospital' || ($tags['healthcare'] ?? null) === 'hospital') {
            return ($tags['emergency'] ?? null) === 'yes' ? 'emergency_24h' : 'hospital';
        }
        if (in_array($amenity, ['clinic'], true) || ($tags['healthcare'] ?? null) === 'centre' || ($tags['healthcare'] ?? null) === 'clinic') {
            return preg_match(self::HEALTH_CENTRE, $label) || ($tags['healthcare'] ?? null) === 'centre' ? 'health_centre' : 'clinic';
        }

        return null;
    }
}
