<?php

return [
    // Upload body limit for one receipt (the file itself is capped at 10 MB by validation).
    'receipt_max_bytes' => 11_534_336,
    // Months in the tab's trend, the running one included.
    'trend_months' => 6,
    // Past invoices listed in GET /me/billing.
    'invoice_history' => 12,
];
