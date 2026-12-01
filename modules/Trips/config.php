<?php

return [
    // OpenRouteService (free plan): road distance from the meeting points to the camp. Empty = estimates only.
    'ors_key' => env('ORS_API_KEY', ''),
    'page_size' => 20,
    // Private camper details stay visible to the organiser this many days after the trip ends.
    'details_days' => 14,
    // Join code: window length, and how many windows either side still count.
    'code_step_seconds' => 30,
    'code_drift_windows' => 1,
    // How far back a code is recognised as "expired" rather than wrong (windows).
    'code_expired_windows' => 20,
    // Wrong codes allowed per request in `code_lock_seconds` before scanning locks.
    'code_max_attempts' => 5,
    'code_lock_seconds' => 600,
    // The day-before reminder goes to trips starting this many hours from the hourly tick.
    // The window is wider than an hour so each trip is caught once.
    'reminder_from_hours' => 20,
    'reminder_to_hours' => 30,
    // Recorded routes (S.3): limits the server checks, the meeting-point rule (500 m, with some
    // slack for the phone's own spacing), and the detailed map cut around each live route.
    'routes' => [
        'max_points' => 2000,
        'max_gap_m' => 600,
        'max_jump_m' => 1000,
        'on_line_m' => 30,
        'corridor_m' => 1000,
        'pmtiles_bin' => env('PMTILES_BIN', 'pmtiles'),
        'pmtiles_source' => env('PMTILES_SOURCE'),
    ],
];
