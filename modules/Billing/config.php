<?php

return [
    // Credits a newly certified organiser gets when the team approves with the trial. Never expire.
    'trial_credits' => 10,
    // Lean plan L.4: to the organiser who sent a new one, on that one's first accepted pack. The default until the
    // team sets it in the admin (Payments settings).
    'referral_credits' => 4,
    // Bought credits last this long after the purchase is accepted.
    'purchase_months' => 12,
    // Upload body limit for one receipt (the file itself is capped at 10 MB by validation).
    'receipt_max_bytes' => 11_534_336,
];
