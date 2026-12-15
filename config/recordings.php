<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ejecutables FFmpeg
    |--------------------------------------------------------------------------
    */

    'ffmpeg_path' => env(
        'FFMPEG_PATH',
        'ffmpeg'
    ),

    'ffprobe_path' => env(
        'FFPROBE_PATH',
        'ffprobe'
    ),

    /*
    |--------------------------------------------------------------------------
    | Almacenamiento
    |--------------------------------------------------------------------------
    */

    'storage' => [

        'temporary_disk' => env(
            'RECORDINGS_TEMP_DISK',
            'local'
        ),

        'destination_disk' => env(
            'RECORDINGS_STORAGE_DISK',
            'r2'
        ),

        'temporary_directory' => 'recordings/temp',

        'destination_directory' => 'recordings',

        'delete_local_after_upload' => (bool) env(
            'RECORDINGS_DELETE_LOCAL_AFTER_UPLOAD',
            true
        ),

        'minimum_free_bytes' => (int) env(
            'RECORDINGS_MINIMUM_FREE_BYTES',
            1073741824
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Grabaciones por eventos
    |--------------------------------------------------------------------------
    */

    'event' => [

        'duration_seconds' => (int) env(
            'RECORDINGS_EVENT_DURATION',
            30
        ),

        'retention_days' => (int) env(
            'RECORDINGS_RETENTION_DAYS',
            7
        ),

        'stream_start_timeout' => 90,

        'process_timeout' => 180,

        'record_audio' => (bool) env(
            'RECORDINGS_RECORD_AUDIO',
            false
        ),

        'container' => 'mp4',

    ],

    /*
    |--------------------------------------------------------------------------
    | Motor de captura concurrente
    |--------------------------------------------------------------------------
    */

    'capture' => [
        'hikconnect_direct' => (bool) env(
            'RECORDINGS_HIKCONNECT_DIRECT',
            false
        ),

        'enabled' => (bool) env(
            'RECORDINGS_CAPTURE_ENABLED',
            false
        ),

        'camera_ids' => array_values(
            array_filter(
                array_map(
                    'intval',
                    explode(
                        ',',
                        (string) env(
                            'RECORDINGS_CAPTURE_CAMERA_IDS',
                            ''
                        )
                    )
                ),
                fn(int $id) => $id > 0
            )
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Subidas a Cloudflare R2
    |--------------------------------------------------------------------------
    */

    'upload' => [

        'attempts' => 5,

        'backoff' => [
            30,
            60,
            120,
            300,
            600,
        ],

        'timeout' => 300,

    ],

    /*
    |--------------------------------------------------------------------------
    | Colas de trabajo
    |--------------------------------------------------------------------------
    */

    'queues' => [

        'connection' => env(
            'RECORDINGS_QUEUE_CONNECTION',
            'database'
        ),

        'events' => 'events',

        'recordings' => 'recordings',

        'playback' => 'recording-playback',

        'processing' => 'recording-processing',

        'uploads' => 'uploads',

    ],

    /*
    |--------------------------------------------------------------------------
    | Reproducción
    |--------------------------------------------------------------------------
    */

    'playback' => [

        'temporary_url_minutes' => 15,

    ],

];
