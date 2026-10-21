<?php

return [
    // Private disk for payment receipts. Never the public media disk.
    'receipts_disk' => env('BILLING_RECEIPTS_DISK', 'local'),
    // Upload body limit for one receipt (the file itself is capped at 10 MB by validation).
    'receipt_max_bytes' => 11_534_336,
    // Months in the tab's trend, the running one included.
    'trend_months' => 6,
    // Past invoices listed in GET /me/billing.
    'invoice_history' => 12,
];
