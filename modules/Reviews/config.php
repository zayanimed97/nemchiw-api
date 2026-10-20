<?php

return [
    // A camper can write or edit their review for this many days after the trip ends.
    'window_days' => 7,
    // An average is shown once a subject has this many approved ratings ("New" before).
    'min_ratings' => 3,
    // Photos per review, for the place part only.
    'max_photos' => 6,
    // Each text (organiser, place).
    'text_max' => 1000,
    // Public lists (reviews, camper photos) per page.
    'page_size' => 20,
];
