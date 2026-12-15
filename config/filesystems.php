<?php

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,

            'visibility' => 'private',

            'directory_visibility' => 'private',

            'permissions' => [

                'file' => [
                    'public' => 0644,
                    'private' => 0660,
                ],

                'dir' => [
                    'public' => 0755,
                    'private' => 02770,
                ],

            ],
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(
                env('APP_URL', 'http://localhost'),
                '/'
            ) . '/storage',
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
            'use_path_style_endpoint' => env(
                'AWS_USE_PATH_STYLE_ENDPOINT',
                false
            ),
            'throw' => false,
            'report' => false,
        ],

        /*
        |--------------------------------------------------------------------------
        | Cloudflare R2 - Grabaciones
        |--------------------------------------------------------------------------
        */

        'r2' => [
            'driver' => 's3',

            'key' => env('R2_ACCESS_KEY_ID'),

            'secret' => env('R2_SECRET_ACCESS_KEY'),

            'region' => env('R2_REGION', 'auto'),

            'bucket' => env('R2_BUCKET'),

            'endpoint' => env('R2_ENDPOINT'),

            'use_path_style_endpoint' => true,

            'visibility' => 'private',

            'throw' => true,

            'report' => true,
        ],

    ],

    'links' => [
        public_path('storage') =>
        storage_path('app/public'),
    ],

];
