<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\MediaMTX\MediaMTXService;
use RuntimeException;
use Throwable;

class CameraStreamService
{
    public function __construct(
        private MediaMTXService $mediaMTX,
        private RtspUrlService $rtspUrlService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Registrar stream en MediaMTX
    |--------------------------------------------------------------------------
    */

    public function register(CameraStream $stream): bool
    {
        try {
            $stream->loadMissing('camera.device');

            if (
                ! $stream->is_active ||
                ! $stream->camera?->is_active ||
                ! $stream->camera?->device?->is_active
            ) {
                throw new RuntimeException(
                    'El stream o su dispositivo está deshabilitado.'
                );
            }

            if (blank($stream->mediamtx_path)) {
                throw new RuntimeException(
                    'El stream no tiene identificador MediaMTX.'
                );
            }

            $device = $stream->camera->device;

            if ($device->usesP2p()) {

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

            $source = $this->rtspUrlService->build($stream);

            $configuration = [
                'source' => $source,

                'rtspTransport' => $stream->transport ?: 'tcp',

                'sourceOnDemand' => config(
                    'mediamtx.stream.source_on_demand',
                    true
                ),

                'sourceOnDemandStartTimeout' => config(
                    'mediamtx.stream.source_on_demand_start_timeout'
                ),

                'sourceOnDemandCloseAfter' => config(
                    'mediamtx.stream.source_on_demand_close_after'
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

            $existing = $this->mediaMTX->getPathConfig(
                $stream->mediamtx_path
            );

            if ($existing === null) {
                $registered = $this->mediaMTX->createPath(
                    $stream->mediamtx_path,
                    $configuration
                );
            } else {
                // No interrumpir una grabación existente.
                unset(
                    $configuration['record'],
                    $configuration['sourceOnDemand']
                );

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
    | Eliminar stream de MediaMTX
    |--------------------------------------------------------------------------
    */

    public function unregister(CameraStream $stream): bool
    {
        try {
            if (blank($stream->mediamtx_path)) {
                return true;
            }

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
