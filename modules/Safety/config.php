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
        'fresh_update' => 'nemchiw_fresh_update',
        'reply' => 'nemchiw_reply',
        'ended' => 'nemchiw_ended',
        'sharing_off' => 'nemchiw_sharing_off',
        'danger' => 'nemchiw_danger',
        'danger_organiser' => 'nemchiw_danger_organiser',
        'danger_self' => 'nemchiw_danger_self',
        'danger_self_organiser' => 'nemchiw_danger_self_organiser',
        'solved' => 'nemchiw_solved',
    ],
    'whatsapp' => [
        // Meta signs webhook calls with the app secret (X-Hub-Signature-256).
        'app_secret' => (string) env('SAFETY_WHATSAPP_APP_SECRET', ''),
        'verify_token' => (string) env('SAFETY_WHATSAPP_VERIFY_TOKEN', ''),
    ],
];
