<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Hik-Connect
    |--------------------------------------------------------------------------
    */

    'hikconnect' => [
        'url' => env(
            'HIKCONNECT_API_URL',
            'http://127.0.0.1:8095'
        ),

        'timeout' => (int) env(
            'HIKCONNECT_API_TIMEOUT',
            60
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dahua Auto Register
    |--------------------------------------------------------------------------
    */

    'dahua_auto_register' => [
        'host' => env(
            'DAHUA_AUTO_REGISTER_HOST',
            '191.96.251.142'
        ),

        'port' => (int) env(
            'DAHUA_AUTO_REGISTER_PORT',
            9500
        ),

        'api_url' => env(
            'DAHUA_AUTO_REGISTER_API_URL',
            'http://127.0.0.1:8096'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | EZVIZ Cloud
    |--------------------------------------------------------------------------
    */

    'ezviz' => [
        'url' => env(
            'EZVIZ_API_URL',
            'http://127.0.0.1:8097'
        ),

        'timeout' => (int) env(
            'EZVIZ_API_TIMEOUT',
            60
        ),

        'events_token' => env(
            'EZVIZ_EVENTS_TOKEN'
        ),

        'event_timezone' => env(
            'EZVIZ_EVENT_TIMEZONE',
            'America/Argentina/Buenos_Aires'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Atalaya Recorder
    |--------------------------------------------------------------------------
    */

    'recorder' => [

        'url' => env(
            'RECORDER_API_URL',
            'http://127.0.0.1:8099'
        ),

        'token' => env(
            'RECORDER_API_TOKEN'
        ),

        'callback_token' => env(
            'RECORDER_CALLBACK_TOKEN'
        ),

    ],

];
