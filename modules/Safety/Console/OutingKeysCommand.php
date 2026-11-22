<?php

namespace Modules\Safety\Console;

use Illuminate\Console\Command;
use Modules\Safety\Outings\OutingCrypto;

/** Prints new outing keys for the env. Changing them invalidates every pass phones hold. */
final class OutingKeysCommand extends Command
{
    protected $signature = 'outings:keys';

    protected $description = 'Print new OUTINGS_SIGNING_KEY and OUTINGS_SEALING_KEY lines for .env';

    public function handle(): int
    {
        $keys = OutingCrypto::newKeys();
        $this->line('OUTINGS_SIGNING_KEY='.$keys['signing']);
        $this->line('OUTINGS_SEALING_KEY='.$keys['sealing']);

        return self::SUCCESS;
    }
}
