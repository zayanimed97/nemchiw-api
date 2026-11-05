<?php

namespace Modules\Care\Console;

use Illuminate\Console\Command;
use Modules\Care\Models\Facility;

/** Writes the snapshot the app bundles (assets/care/facilities.json), so nearest care works before any sync. */
final class ExportSnapshotCommand extends Command
{
    protected $signature = 'care:export {path : where to write the JSON}';

    protected $description = 'Export live facilities for the app bundle';

    public function handle(): int
    {
        $data = Facility::query()->where('status', 'live')->orderBy('id')->get()->map(fn (Facility $f) => $f->toFeed())->values()->all();
        file_put_contents((string) $this->argument('path'), json_encode(['version' => now()->getTimestamp(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        $this->info(count($data).' facilities written.');

        return self::SUCCESS;
    }
}
