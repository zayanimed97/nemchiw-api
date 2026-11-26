<?php

namespace Modules\Safety\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Safety\Actions\SendMilestones;

/** Runs the arrival and evening messages once. --now sends the evening outside 21:00–22:59 (development). */
final class MilestonesCommand extends Command
{
    protected $signature = 'safety:milestones {--now : send the evening message even outside 21:00–22:59 Tunis}';

    protected $description = 'Send the arrival and evening safety messages that are due';

    public function handle(SendMilestones $send): int
    {
        $this->info($send(CarbonImmutable::now(), (bool) $this->option('now')).' messages sent.');

        return self::SUCCESS;
    }
}
