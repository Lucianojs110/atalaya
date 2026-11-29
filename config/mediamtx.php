<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MediaMTX Control API
    |--------------------------------------------------------------------------
    */

    'api_url' => env('MEDIAMTX_API_URL', 'http://127.0.0.1:9997'),

    'api_username' => env('MEDIAMTX_API_USERNAME'),

    'api_password' => env('MEDIAMTX_API_PASSWORD'),

    'timeout' => (int) env('MEDIAMTX_TIMEOUT', 10),

    'connect_timeout' => (int) env('MEDIAMTX_CONNECT_TIMEOUT', 5),

    /*
    |--------------------------------------------------------------------------
    | Streaming
    |--------------------------------------------------------------------------
    */

    'webrtc_url' => env('MEDIAMTX_WEBRTC_URL', 'http://localhost:8889'),

    'hls_url' => env('MEDIAMTX_HLS_URL', 'http://localhost:8888'),

    'rtsp_url' => env('MEDIAMTX_RTSP_URL', 'rtsp://127.0.0.1:8554'),

    'playback_url' => env('MEDIAMTX_PLAYBACK_URL', 'http://localhost:9996'),

    /*
    |--------------------------------------------------------------------------
    | Default stream settings
    |--------------------------------------------------------------------------
    */

    'stream' => [
        'rtsp_transport' => 'tcp',
        'source_on_demand' => true,
        'source_on_demand_start_timeout' => '10s',
        'source_on_demand_close_after' => '10s',
    ],

    /*
    |--------------------------------------------------------------------------
    | Recording
    |--------------------------------------------------------------------------
    */

    'recording' => [
        'enabled' => false,

        'path' => env(
            'MEDIAMTX_RECORD_PATH',
            './recordings/%path/%Y-%m-%d_%H-%M-%S-%f_%z'
        ),

        'format' => 'fmp4',
        'part_duration' => '1s',
        'segment_duration' => '5m',
        'delete_after' => '168h',
    ],

    'webrtc_internal_url' => env(
        'MEDIAMTX_WEBRTC_INTERNAL_URL',
        'http://127.0.0.1:8889'
    ),

];
