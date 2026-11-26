<?php

return [
    // whatsapp in production; log (messages written to the log and safety_messages) in development.
    'channel' => env('SAFETY_CHANNEL', 'log'),
    // Our template names → the names approved by Meta. Same account and token as OTP (otp.whatsapp).
    'templates' => [
        'contact_confirm' => 'nemchiw_contact_confirm',
        'trip_contact_confirm' => 'nemchiw_trip_contact_confirm',
        'contact_added' => 'nemchiw_contact_added',
        'update' => 'nemchiw_update',
        'group_update' => 'nemchiw_group_update',
        'arrived' => 'nemchiw_arrived',
        'evening' => 'nemchiw_evening',
        'group_arrived' => 'nemchiw_group_arrived',
        'group_evening' => 'nemchiw_group_evening',
        'fresh_update' => 'nemchiw_fresh_update',
        'reply' => 'nemchiw_reply',
        'ended' => 'nemchiw_ended',
        'sharing_off' => 'nemchiw_sharing_off',
        'danger' => 'nemchiw_danger',
        'danger_organiser' => 'nemchiw_danger_organiser',
        'danger_self' => 'nemchiw_danger_self',
        'danger_self_organiser' => 'nemchiw_danger_self_organiser',
        'solved' => 'nemchiw_solved',
        'danger_outing' => 'nemchiw_danger_outing',
        'danger_self_outing' => 'nemchiw_danger_self_outing',
        'solved_outing' => 'nemchiw_solved_outing',
        'ended_outing' => 'nemchiw_ended_outing',
    ],
    // Outings (S.4): the server signs identity passes (Ed25519) and opens sealed member secrets
    // (X25519). Base64 of 32 random bytes each: php artisan outings:keys.
    'outings' => [
        'signing_key' => env('OUTINGS_SIGNING_KEY'),
        'sealing_key' => env('OUTINGS_SEALING_KEY'),
    ],
    'whatsapp' => [
        // Meta signs webhook calls with the app secret (X-Hub-Signature-256).
        'app_secret' => (string) env('SAFETY_WHATSAPP_APP_SECRET', ''),
        'verify_token' => (string) env('SAFETY_WHATSAPP_VERIFY_TOKEN', ''),
    ],
];
