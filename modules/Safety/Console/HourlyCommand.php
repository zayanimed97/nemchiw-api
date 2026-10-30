<?php

namespace Modules\Safety\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Safety\Actions\SendHourly;

/** Runs the hourly update. --now runs it outside 07:00–23:00 (development). */
final class HourlyCommand extends Command
{
    protected $signature = 'safety:hourly {--now : send even outside 07:00–23:00 Tunis}';

    protected $description = 'Send the hourly safety updates to confirmed contacts';

    public function handle(SendHourly $send): int
    {
        $this->info($send(CarbonImmutable::now(), (bool) $this->option('now')).' messages sent.');

        return self::SUCCESS;
    }
}
