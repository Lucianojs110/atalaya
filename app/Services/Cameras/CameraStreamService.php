<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\MediaMTX\MediaMTXService;
use App\Services\P2p\HikConnectService;
use RuntimeException;
use Throwable;

class CameraStreamService
{
    public function __construct(
        private MediaMTXService $mediaMTX,
        private RtspUrlService $rtspUrlService,
        private HikConnectService $hikConnect
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Registrar stream en MediaMTX
    |--------------------------------------------------------------------------
    */

    public function register(CameraStream $stream): bool
    {
        try {
            $stream->loadMissing('camera.device.cloudAccount');

            if (
                ! $stream->is_active ||
                ! $stream->camera?->is_active ||
                ! $stream->camera?->device?->is_active
            ) {
                throw new RuntimeException(
                    'El stream o su dispositivo está deshabilitado.'
                );
            }

            $device = $stream->camera->device;

            $isHikConnect = $device->usesHikConnect();

            /*
            |--------------------------------------------------------------------------
            | Hik-Connect
            |--------------------------------------------------------------------------
            */

            if ($isHikConnect) {

                if (! $device->isHikConnectConfigured()) {
                    throw new RuntimeException(
                        'El dispositivo Hik-Connect no está configurado.'
                    );
                }

                $stream->update([
                    'mediamtx_path' => $this->hikConnect
                        ->resolvePath($stream),
                ]);
            }

            if (blank($stream->mediamtx_path)) {
                throw new RuntimeException(
                    'El stream no tiene identificador MediaMTX.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Dahua P2P
            |--------------------------------------------------------------------------
            */

            if ($device->usesP2p() && ! $isHikConnect) {

                if (! config('p2p.enabled')) {
                    throw new RuntimeException(
                        'El servicio P2P está deshabilitado.'
                    );
                }

                if (! $device->isP2pConnected()) {
                    throw new RuntimeException(
                        'El dispositivo P2P no está conectado.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Fuente de video
            |--------------------------------------------------------------------------
            */

            $source = $isHikConnect
                ? 'publisher'
                : $this->rtspUrlService->build($stream);

            $configuration = [
                'source' => $source,

                'sourceOnDemand' => $isHikConnect
                    ? false
                    : config(
                        'mediamtx.stream.source_on_demand',
                        true
                    ),

                'record' => false,

                'recordPath' => config(
                    'mediamtx.recording.path'
                ),

                'recordFormat' => config(
                    'mediamtx.recording.format'
                ),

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

            /*
            |--------------------------------------------------------------------------
            | Configuración para fuentes RTSP externas
            |--------------------------------------------------------------------------
            */

            if (! $isHikConnect) {

                $configuration['rtspTransport'] =
                    $stream->transport ?: 'tcp';

                $configuration['sourceOnDemandStartTimeout'] =
                    config(
                        'mediamtx.stream.source_on_demand_start_timeout'
                    );

                $configuration['sourceOnDemandCloseAfter'] =
                    config(
                        'mediamtx.stream.source_on_demand_close_after'
                    );
            }

            /*
            |--------------------------------------------------------------------------
            | Crear o actualizar ruta
            |--------------------------------------------------------------------------
            */

            $existing = $this->mediaMTX->getPathConfig(
                $stream->mediamtx_path
            );

            if ($existing === null) {

                $registered = $this->mediaMTX->createPath(
                    $stream->mediamtx_path,
                    $configuration
                );
            } else {

                // Preservar una grabación existente.
                unset($configuration['record']);

                if (! $isHikConnect) {
                    unset($configuration['sourceOnDemand']);
                }

                $registered = $this->mediaMTX->updatePath(
                    $stream->mediamtx_path,
                    $configuration
                );
            }

            if (! $registered) {
                throw new RuntimeException(
                    'No se pudo registrar el stream.'
                );
            }

            $stream->update([
                'status' => CameraStream::STATUS_UNKNOWN,
                'last_error' => null,
            ]);

            return true;
        } catch (Throwable $exception) {

            $stream->markError(
                'No se pudo registrar el stream en MediaMTX.'
            );

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Registrar todos los streams de una cámara
    |--------------------------------------------------------------------------
    */

    public function registerCamera(Camera $camera): array
    {
        $results = [];

        foreach ($camera->streams()->active()->get() as $stream) {

            $results[$stream->type] = $this->register($stream);
        }

        return $results;
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar transmisión en vivo
    |--------------------------------------------------------------------------
    */

    public function startLive(CameraStream $stream): bool
    {
        try {
            $stream->loadMissing('camera.device.cloudAccount');

            $camera = $stream->camera;
            $device = $camera?->device;

            if (
                ! $device ||
                ! $device->is_active ||
                ! $camera->is_active ||
                ! $stream->is_active
            ) {
                throw new RuntimeException(
                    'La cámara o el stream está deshabilitado.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Hik-Connect
            |--------------------------------------------------------------------------
            */

            if ($device->usesHikConnect()) {

                if (! $device->isHikConnectConfigured()) {
                    throw new RuntimeException(
                        'El dispositivo Hik-Connect no está configurado.'
                    );
                }

                $path = $this->hikConnect->resolvePath($stream);

                $configuration = $this->mediaMTX->getPathConfig(
                    $path
                );

                if (
                    $stream->mediamtx_path !== $path ||
                    $configuration === null ||
                    ($configuration['source'] ?? null) !== 'publisher'
                ) {
                    if (! $this->register($stream)) {
                        return false;
                    }
                }

                $this->hikConnect->startStream($stream);

                return true;
            }

            /*
            |--------------------------------------------------------------------------
            | Conexión directa, VPN o Dahua
            |--------------------------------------------------------------------------
            */

            if (blank($stream->mediamtx_path)) {
                throw new RuntimeException(
                    'El stream no tiene identificador MediaMTX.'
                );
            }

            if (
                $this->mediaMTX->getPathConfig(
                    $stream->mediamtx_path
                ) === null
            ) {
                return $this->register($stream);
            }

            // MediaMTX inicia estas fuentes bajo demanda.

            return true;
        } catch (Throwable $exception) {

            $stream->markError(
                'No se pudo iniciar la transmisión.'
            );

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar stream de MediaMTX
    |--------------------------------------------------------------------------
    */

    public function unregister(CameraStream $stream): bool
    {
        try {
            $stream->loadMissing('camera.device');

            if (blank($stream->mediamtx_path)) {
                return true;
            }

            /*
            |--------------------------------------------------------------------------
            | Detener worker Hik-Connect
            |--------------------------------------------------------------------------
            */

            if ($stream->camera?->device?->usesHikConnect()) {

                if (! $this->hikConnect->stopStream($stream)) {
                    throw new RuntimeException(
                        'No se pudo detener el worker Hik-Connect.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Eliminar ruta MediaMTX
            |--------------------------------------------------------------------------
            */

            $deleted = $this->mediaMTX->deletePath(
                $stream->mediamtx_path
            );

            if ($deleted) {
                $stream->update([
                    'status' => CameraStream::STATUS_UNKNOWN,
                    'last_error' => null,
                ]);
            }

            return $deleted;
        } catch (Throwable $exception) {

            $stream->markError(
                'No se pudo eliminar el stream de MediaMTX.'
            );

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar estado y características
    |--------------------------------------------------------------------------
    */

    public function refreshStatus(CameraStream $stream): bool
    {
        try {
            if (blank($stream->mediamtx_path)) {
                return false;
            }

            $path = $this->mediaMTX->getPath(
                $stream->mediamtx_path
            );

            if (! ($path['ready'] ?? false)) {

                // Un stream bajo demanda puede estar inactivo
                // sin que la cámara esté desconectada.

                $stream->update([
                    'status' => CameraStream::STATUS_UNKNOWN,
                    'last_checked_at' => now(),
                    'last_error' => null,
                ]);

                return false;
            }

            $data = [
                'status' => CameraStream::STATUS_ONLINE,
                'last_seen_at' => now(),
                'last_checked_at' => now(),
                'last_error' => null,
                'has_audio' => false,
                'audio_codec' => null,
            ];

            foreach ($path['tracks2'] ?? [] as $track) {

                $codec = $track['codec'] ?? null;

                $properties = $track['codecProps'] ?? [];

                /*
                |--------------------------------------------------------------------------
                | Video
                |--------------------------------------------------------------------------
                */

                if (
                    in_array($codec, [
                        'H264',
                        'H265',
                        'AV1',
                        'VP8',
                        'VP9',
                        'MJPEG',
                    ], true)
                ) {
                    $data['video_codec'] = $codec;

                    $data['width'] =
                        $properties['width'] ?? null;

                    $data['height'] =
                        $properties['height'] ?? null;
                }

                /*
                |--------------------------------------------------------------------------
                | Audio
                |--------------------------------------------------------------------------
                */

                if (
                    isset($properties['sampleRate']) ||
                    in_array($codec, [
                        'MPEG-4 Audio',
                        'Opus',
                        'G711',
                        'G722',
                        'LPCM',
                    ], true)
                ) {
                    $data['has_audio'] = true;
                    $data['audio_codec'] = $codec;
                }
            }

            $stream->update($data);

            $stream->camera->markOnline();

            return true;
        } catch (Throwable $exception) {

            $stream->markError(
                'No se pudo consultar el estado del stream.'
            );

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar disponibilidad
    |--------------------------------------------------------------------------
    */

    public function isReady(CameraStream $stream): bool
    {
        if (blank($stream->mediamtx_path)) {
            return false;
        }

        try {
            return $this->mediaMTX->isReady(
                $stream->mediamtx_path
            );
        } catch (Throwable) {

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | URLs de reproducción
    |--------------------------------------------------------------------------
    */

    public function getWebRtcUrl(CameraStream $stream): string
    {
        return $this->mediaMTX->getWebRtcUrl(
            $stream->mediamtx_path
        );
    }

    public function getHlsUrl(CameraStream $stream): string
    {
        return $this->mediaMTX->getHlsUrl(
            $stream->mediamtx_path
        );
    }

    public function getRtspUrl(CameraStream $stream): string
    {
        return $this->mediaMTX->getRtspUrl(
            $stream->mediamtx_path
        );
    }
}
