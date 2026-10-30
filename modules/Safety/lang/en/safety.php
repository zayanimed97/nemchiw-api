<?php

// WhatsApp texts. Facts only: never alarmed wording. Each template's params are in the order Meta numbers them.
return [
    'contact_confirm' => "*:name added you as their emergency contact on Nemchiw.*\nDuring :name's camping trips we can send you an update every hour from 07:00 to 23:00: when we last heard from their phone, its battery and signal, and who you can call.\nGet updates?",
    'reply' => ':text',

    'confirmed_reply' => "Done. We'll write to you during :names's trips. Reply *stop* at any time.",
    'declined_reply' => "OK, we won't send you updates.",
    'paused_reply' => 'Paused. The next update comes at 07:00, or write *update* at any time.',
    'stopped_reply' => "Stopped. You won't get any more updates.",
    'language_reply' => "From now on we'll write to you in English.",
    'help_reply' => 'Write *update* for the latest news, *pause* to stop until morning, or *stop* to stop updates.',
];
