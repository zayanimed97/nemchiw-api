<?php

namespace Modules\Care\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Care\Models\Facility;

/**
 * Seeds a server with no facilities from the snapshot the app bundles (assets/care/facilities.json),
 * keeping the ids phones already hold. For a fresh server when the Overpass export isn't at hand;
 * the OpenStreetMap refs aren't in the snapshot, so a later care:import-osm adds its places anew.
 */
final class ImportSnapshotCommand extends Command
{
    protected $signature = 'care:import-snapshot {file : the app\'s assets/care/facilities.json}';

    protected $description = 'Seed an empty server with the facilities the app bundles';

    public function handle(): int
    {
        if (Facility::withTrashed()->exists()) {
            $this->error('This server already has facilities: use care:import-osm.');

            return self::FAILURE;
        }
        $data = json_decode((string) file_get_contents((string) $this->argument('file')), true)['data'] ?? [];
        DB::transaction(function () use ($data) {
            foreach ($data as $f) {
                Facility::query()->create([
                    'id' => $f['id'], 'name_ar' => $f['name']['ar'], 'name_fr' => $f['name']['fr'], 'name_en' => $f['name']['en'],
                    'kind' => $f['kind'], 'latitude' => $f['latitude'], 'longitude' => $f['longitude'],
                    'phone' => $f['phone'], 'governorate' => $f['governorate'],
                    'source' => 'osm', 'status' => 'live', 'checked_at' => $f['checked'] ? now() : null,
                ]);
            }
        });
        $this->info(count($data).' facilities imported.');

        return self::SUCCESS;
    }
}
