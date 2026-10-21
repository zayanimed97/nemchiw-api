<?php

return [
    'disk' => env('PHOTOS_DISK', 'photos'),
    // Upload body limit for POST /me/photo (the file itself is capped at 5 MB by validation).
    'max_body_bytes' => 6_291_456,
    // Decoding images is the heaviest thing the API does: cap it per person.
    'uploads_per_hour' => 10,
    // Chat photos are private: never a public disk.
    'chat_disk' => env('CHAT_PHOTOS_DISK', 'local'),
    // Payment receipts (billing): private, one WebP each, read only by the admin.
    'receipts_disk' => env('BILLING_RECEIPTS_DISK', 'local'),
];
