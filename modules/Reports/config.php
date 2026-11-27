<?php

return [
    // The reasons a report may give, per target. The app shows the same lists.
    'reasons' => [
        'user' => ['no_show', 'behaviour', 'harassment', 'fake_profile', 'inappropriate_photo', 'false_alarm', 'other'],
        'trip' => ['not_as_described', 'unsafe', 'asked_for_money', 'organiser_not_leading', 'other'],
        'review' => ['inappropriate', 'personal_info', 'off_topic', 'other'],
        'photo' => ['inappropriate', 'no_consent', 'wrong_place', 'other'],
        'place' => ['wrong_info', 'closed', 'unsafe', 'other'],
    ],
    // What an admin may decide, per target. A new report never records a cancellation.
    'outcomes' => [
        // removed = the profile photo goes (it shows unchecked since lean plan L.2); the person stays.
        'user' => ['dismissed', 'warned', 'removed', 'banned'],
        'trip' => ['dismissed', 'warned', 'banned'],
        'review' => ['dismissed', 'warned', 'removed', 'banned'],
        'photo' => ['dismissed', 'warned', 'removed', 'banned'],
        'place' => ['dismissed', 'resolved'],
    ],
    'note_max' => 500,
];
