<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // The detailed offline map around each live route: public, named by content hash.
        'route_corridors' => [
            'driver' => 'local',
            'root' => public_path('media/corridors'),
            'visibility' => 'public',
            'throw' => true,
        ],

        // Place photos: public, immutable (named by content hash), served by the web server.
        'place_photos' => [
            'driver' => 'local',
            'root' => public_path('media/places'),
            'visibility' => 'public',
            'throw' => true,
        ],

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false, // no signed storage route: files leave only through the API
            'throw' => false,
            'report' => false,
        ],

        // Review photos: private until the review is approved (admins and the author read them
        // through the API), then copied to the public web root, named by content hash.
        'review_photos_private' => [
            'driver' => 'local',
            'root' => storage_path('app/private/reviews'),
            'serve' => false,
            'throw' => true,
            'visibility' => 'private',
        ],

        'review_photos' => [
            'driver' => 'local',
            'root' => public_path('media/reviews'),
            'visibility' => 'public',
            'throw' => true,
        ],

        // Profile photos: private, outside the web root, served only by Media's photo route.
        'photos' => [
            'driver' => 'local',
            'root' => storage_path('app/private/photos'),
            'serve' => false,
            'throw' => true,
            'visibility' => 'private',
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
