<?php

return [

    'enabled' => env('P2P_ENABLED', false),

    'rtsp_host' => env('P2P_RTSP_HOST', '127.0.0.1'),

    'ports' => [
        'start' => (int) env('P2P_PORT_START', 18554),
        'end' => (int) env('P2P_PORT_END', 19554),
    ],

    'docker' => [
        'network' => env('P2P_DOCKER_NETWORK', 'cameras'),
        'container_prefix' => 'atalaya-p2p-',
        'bind_address' => '127.0.0.1',
    ],

    'dahua' => [
        'enabled' => env('P2P_DAHUA_ENABLED', true),

        'image' => env(
            'P2P_DAHUA_IMAGE',
            'ghcr.io/blackjid/dahua-p2p:latest'
        ),

        'internal_port' => 8554,
    ],

    'connection' => [
        'timeout' => 60,
        'health_check_interval' => 60,
        'max_retries' => 3,
        'retry_delay' => 30,
    ],

    'queue' => env('P2P_QUEUE', 'p2p'),

    'reconnect' => [

        'enabled' => env(
            'P2P_AUTO_RECONNECT',
            true
        ),

        'retry_interval' => (int) env(
            'P2P_RECONNECT_INTERVAL',
            120
        ),

    ],

    'connection' => [
        'timeout' => 60,
        'health_check_interval' => 60,
        'health_max_failures' => 3,
        'max_retries' => 3,
        'retry_delay' => 30,
    ],

];
