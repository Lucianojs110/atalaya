<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\MediaMTX\MediaMTXService;
use App\Services\P2p\HikConnectService;
use App\Services\AutoRegister\DahuaAutoRegisterService;
use RuntimeException;
use Throwable;

class CameraStreamService
{
    public function __construct(
        private MediaMTXService $mediaMTX,
        private RtspUrlService $rtspUrlService,
        private HikConnectService $hikConnect,
        private DahuaAutoRegisterService $dahuaAutoRegister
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

            $isAutoRegister = $device->usesAutoRegister();

            $isPublisher = $isHikConnect || $isAutoRegister;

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

            /*
            |--------------------------------------------------------------------------
            | Registro activo Dahua
            |--------------------------------------------------------------------------
            */

            if ($isAutoRegister) {

                if (! $device->isAutoRegisterConfigured()) {
                    throw new RuntimeException(
                        'El dispositivo no está configurado para Registro activo.'
                    );
                }

                if (! in_array($stream->type, ['main', 'sub'], true)) {
                    throw new RuntimeException(
                        'Tipo de stream no compatible con Registro activo.'
                    );
                }

                $stream->update([
                    'mediamtx_path' => $this->dahuaAutoRegister
                        ->resolvePath($stream),
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Validar identificador MediaMTX
            |--------------------------------------------------------------------------
            */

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

            $source = $isPublisher
                ? 'publisher'
                : $this->rtspUrlService->build($stream);

            $configuration = [

                'source' => $source,

                'sourceOnDemand' => $isPublisher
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

            if (! $isPublisher) {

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
            | Consultar configuración existente
            |--------------------------------------------------------------------------
            */

            $existing = $this->mediaMTX->getPathConfig(
                $stream->mediamtx_path
            );

            /*
            |--------------------------------------------------------------------------
            | Crear o actualizar ruta
            |--------------------------------------------------------------------------
            */

            if ($existing === null) {

                $registered = $this->mediaMTX->createPath(
                    $stream->mediamtx_path,
                    $configuration
                );
            } else {

                $sourceChanged =
                    ($existing['source'] ?? null) !== $source;

                /*
                |--------------------------------------------------------------------------
                | Proteger grabaciones activas
                |--------------------------------------------------------------------------
                */

                if (
                    $sourceChanged
                    && ($existing['record'] ?? false)
                ) {
                    throw new RuntimeException(
                        'No se puede cambiar la fuente de un stream '
                            . 'mientras está grabando.'
                    );
                }

                // Preservar la configuración de grabación existente.
                unset($configuration['record']);

                /*
                |--------------------------------------------------------------------------
                | Preservar sourceOnDemand
                |--------------------------------------------------------------------------
                |
                | Si cambia la fuente, aplicar la configuración nueva.
                | Los publishers siempre utilizan sourceOnDemand=false.
                |
                */

                if (! $isPublisher && ! $sourceChanged) {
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

            /*
            |--------------------------------------------------------------------------
            | Actualizar estado
            |--------------------------------------------------------------------------
            */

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
            | Registro activo Dahua
            |--------------------------------------------------------------------------
            */

            if ($device->usesAutoRegister()) {

                if (! $device->isAutoRegisterConfigured()) {
                    throw new RuntimeException(
                        'El dispositivo no está configurado para Registro activo.'
                    );
                }

                $path = $this->dahuaAutoRegister
                    ->resolvePath($stream);

                $configuration = $this->mediaMTX->getPathConfig(
                    $path
                );

                if (
                    $stream->mediamtx_path !== $path ||
                    $configuration === null ||
                    ($configuration['source'] ?? null) !== 'publisher' ||
                    ($configuration['sourceOnDemand'] ?? false)
                ) {
                    if (! $this->register($stream)) {
                        return false;
                    }
                }

                $this->dahuaAutoRegister->startStream($stream);

                return true;
            }

            /*
            |--------------------------------------------------------------------------
            | Dahua P2P
            |--------------------------------------------------------------------------
            */

            if ($device->usesDahuaP2p()) {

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
            | Conexión directa, VPN o Dahua P2P
            |--------------------------------------------------------------------------
            */

            if (blank($stream->mediamtx_path)) {
                throw new RuntimeException(
                    'El stream no tiene identificador MediaMTX.'
                );
            }

            $configuration = $this->mediaMTX->getPathConfig(
                $stream->mediamtx_path
            );

            if (
                $configuration === null ||
                ($configuration['source'] ?? null) === 'publisher'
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

            $device = $stream->camera?->device;

            /*
            |--------------------------------------------------------------------------
            | Proteger grabaciones activas
            |--------------------------------------------------------------------------
            */

            $configuration = $this->mediaMTX->getPathConfig(
                $stream->mediamtx_path
            );

            if ($configuration['record'] ?? false) {
                throw new RuntimeException(
                    'No se puede eliminar un stream mientras está grabando.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Detener worker Hik-Connect
            |--------------------------------------------------------------------------
            */

            if ($device?->usesHikConnect()) {

                if (! $this->hikConnect->stopStream($stream)) {
                    throw new RuntimeException(
                        'No se pudo detener el worker Hik-Connect.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Detener worker Dahua Auto Register
            |--------------------------------------------------------------------------
            */

            if ($device?->usesAutoRegister()) {

                if (! $this->dahuaAutoRegister->stopStream($stream)) {
                    throw new RuntimeException(
                        'No se pudo detener el stream de Registro activo.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Eliminar ruta MediaMTX
            |--------------------------------------------------------------------------
            */

            $deleted = $configuration === null
                ? true
                : $this->mediaMTX->deletePath(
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

                /*
                |--------------------------------------------------------------------------
                | Stream bajo demanda
                |--------------------------------------------------------------------------
                |
                | Un stream puede estar inactivo sin que la cámara
                | o el dispositivo estén desconectados.
                |
                */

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
