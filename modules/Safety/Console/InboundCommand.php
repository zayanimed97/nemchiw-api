<?php

namespace Modules\Safety\Console;

use Illuminate\Console\Command;
use Modules\Safety\Actions\HandleInbound;

/** Development: pretend a contact wrote to us on WhatsApp. */
final class InboundCommand extends Command
{
    protected $signature = 'safety:inbound {phone : +216…} {text : what they wrote, or a button payload}';

    protected $description = 'Simulate an inbound WhatsApp message to the safety bot';

    public function handle(HandleInbound $handle): int
    {
        $handle((string) $this->argument('phone'), (string) $this->argument('text'));
        $this->info('Handled. See safety_messages (or the log) for the reply.');

        return self::SUCCESS;
    }
}
