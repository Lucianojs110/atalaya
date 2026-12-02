<?php

namespace App\Services\MediaMTX;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class MediaMTXService
{
    protected function client(): PendingRequest
    {
        $client = Http::baseUrl(
            rtrim(config('mediamtx.api_url'), '/')
        )
            ->acceptJson()
            ->asJson()
            ->timeout(config('mediamtx.timeout', 10))
            ->connectTimeout(config('mediamtx.connect_timeout', 5));

        if (config('mediamtx.api_username')) {
            $client->withBasicAuth(
                config('mediamtx.api_username'),
                config('mediamtx.api_password', '') ?? ''
            );
        }

        return $client;
    }

    public function isAvailable(): bool
    {
        try {
            return $this->client()
                ->get('/v3/config/global/get')
                ->successful();
        } catch (\Exception) {
            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Active paths
    |--------------------------------------------------------------------------
    */

    public function getPaths(int $page = 0, int $itemsPerPage = 100): array
    {
        return $this->client()
            ->get('/v3/paths/list', [
                'page' => $page,
                'itemsPerPage' => $itemsPerPage,
            ])
            ->throw()
            ->json();
    }

    public function getPath(string $name): ?array
    {
        $response = $this->client()
            ->get('/v3/paths/get/' . rawurlencode($name));

        if ($response->notFound()) {
            return null;
        }

        return $response->throw()->json();
    }

    public function isReady(string $name): bool
    {
        return (bool) ($this->getPath($name)['ready'] ?? false);
    }

    /*
    |--------------------------------------------------------------------------
    | Path configuration
    |--------------------------------------------------------------------------
    */

    public function getConfiguredPaths(
        int $page = 0,
        int $itemsPerPage = 100
    ): array {
        return $this->client()
            ->get('/v3/config/paths/list', [
                'page' => $page,
                'itemsPerPage' => $itemsPerPage,
            ])
            ->throw()
            ->json();
    }

    public function getPathConfig(string $name): ?array
    {
        $response = $this->client()
            ->get('/v3/config/paths/get/' . rawurlencode($name));

        if ($response->notFound()) {
            return null;
        }

        return $response->throw()->json();
    }

    public function createPath(
        string $name,
        array $configuration
    ): bool {
        return $this->client()
            ->post(
                '/v3/config/paths/add/' . rawurlencode($name),
                $configuration
            )
            ->throw()
            ->successful();
    }

    public function updatePath(
        string $name,
        array $configuration
    ): bool {
        return $this->client()
            ->patch(
                '/v3/config/paths/patch/' . rawurlencode($name),
                $configuration
            )
            ->throw()
            ->successful();
    }

    public function deletePath(string $name): bool
    {
        $response = $this->client()
            ->delete(
                '/v3/config/paths/delete/' . rawurlencode($name)
            );

        if ($response->notFound()) {
            return true;
        }

        return $response->throw()->successful();
    }

    /*
    |--------------------------------------------------------------------------
    | RTSP streams
    |--------------------------------------------------------------------------
    */

    public function registerRtspStream(
        string $name,
        string $source,
        bool $record = false
    ): bool {
        $configuration = [
            'source' => $source,

            'rtspTransport' => config(
                'mediamtx.stream.rtsp_transport'
            ),

            'sourceOnDemand' => $record
                ? false
                : config('mediamtx.stream.source_on_demand'),

            'sourceOnDemandStartTimeout' => config(
                'mediamtx.stream.source_on_demand_start_timeout'
            ),

            'sourceOnDemandCloseAfter' => config(
                'mediamtx.stream.source_on_demand_close_after'
            ),

            'record' => $record,

            'recordPath' => config('mediamtx.recording.path'),

            'recordFormat' => config('mediamtx.recording.format'),

            'recordPartDuration' => config(
                'mediamtx.recording.part_duration'
            ),

            'recordSegmentDuration' => config(
                'mediamtx.recording.segment_duration'
            ),

            'recordDeleteAfter' => config(
                'mediamtx.recording.delete_after'
            ),
        ];

        if ($this->getPathConfig($name) !== null) {
            return $this->updatePath($name, $configuration);
        }

        return $this->createPath($name, $configuration);
    }

    /*
    |--------------------------------------------------------------------------
    | Recording
    |--------------------------------------------------------------------------
    */

    public function startRecording(string $name): bool
    {
        return $this->updatePath($name, [
            'sourceOnDemand' => false,
            'record' => true,
        ]);
    }

    public function stopRecording(string $name): bool
    {
        $configuration = $this->getPathConfig($name);

        if ($configuration === null) {
            return false;
        }

        $isPublisher =
            ($configuration['source'] ?? null) === 'publisher';

        return $this->updatePath($name, [
            'record' => false,

            'sourceOnDemand' => $isPublisher
                ? false
                : config(
                    'mediamtx.stream.source_on_demand',
                    true
                ),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Streaming URLs
    |--------------------------------------------------------------------------
    */

    public function getWebRtcUrl(string $name): string
    {
        return rtrim(config('mediamtx.webrtc_url'), '/')
            . '/' . rawurlencode($name) . '/';
    }

    public function getHlsUrl(string $name): string
    {
        return rtrim(config('mediamtx.hls_url'), '/')
            . '/' . rawurlencode($name) . '/index.m3u8';
    }

    public function getRtspUrl(string $name): string
    {
        return rtrim(config('mediamtx.rtsp_url'), '/')
            . '/' . rawurlencode($name);
    }
}
