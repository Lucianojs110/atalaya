<?php

namespace App\Services\Recordings;

use App\Models\CameraStream;
use App\Models\Recording;
use App\Services\Cameras\CameraActivationService;
use App\Services\Cameras\CameraStreamService;
use App\Services\P2p\HikConnectService;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RecordingCaptureService
{
    public function __construct(
        protected RecorderService $recorderService,
        protected CameraStreamService $streamService,
        protected CameraActivationService $activationService,
        protected RecordingStorageService $storageService,
        protected HikConnectService $hikConnectService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Solicitar captura asíncrona
    |--------------------------------------------------------------------------
    */

    public function start(
        Recording $recording,
        CameraStream $stream,
        int $duration,
        bool $recordAudio = false
    ): array {

        $startedAt = microtime(true);

        $stream->refresh();

        $stream->loadMissing('camera.device.site');

        $camera = $stream->camera;

        $device = $camera?->device;

        /*
        |--------------------------------------------------------------------------
        | Validar cámara y privacidad
        |--------------------------------------------------------------------------
        */

        if (
            ! $camera
            || ! $device
            || ! $this->activationService->isOperational($camera)
            || ! $stream->is_active
        ) {

            throw new RuntimeException(
                'La cámara o transmisión no está disponible.'
            );
        }

        if (
            (int) $recording->camera_id !== (int) $camera->id
            || (int) $recording->camera_stream_id !== (int) $stream->id
        ) {

            throw new RuntimeException(
                'La transmisión no corresponde a la grabación.'
            );
        }

        if ($duration < 1 || $duration > 300) {

            throw new RuntimeException(
                'La duración de captura no es válida.'
            );
        }

        if (
            ($recording->metadata['capture_engine'] ?? null)
            !== 'atalaya-recorder'
        ) {

            throw new RuntimeException(
                'La grabación no está asignada al motor Recorder.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Preparar almacenamiento compartido
        |--------------------------------------------------------------------------
        */

        $this->storageService->prepareLocalPath(
            $recording->file_path
        );

        /*
        |--------------------------------------------------------------------------
        | Captura directa HikConnect
        |--------------------------------------------------------------------------
        |
        | Se selecciona automáticamente según el dispositivo.
        | No requiere configuraciones adicionales por cámara.
        |
        | Debe ejecutarse antes de activar MediaMTX para
        | conservar el primer IDR recibido desde HikConnect.
        |
        */

        if (
            $device->usesHikConnect()
            && ! $recordAudio
        ) {

            $camera->refresh();

            $stream->refresh();

            if (
                ! $this->activationService->isOperational($camera)
                || ! $stream->is_active
            ) {

                throw new RuntimeException(
                    'La cámara fue desactivada antes de iniciar la captura.'
                );
            }

            $requestStartedAt = microtime(true);

            try {

                $result = $this->hikConnectService->startRecording(
                    stream: $stream,
                    recording: $recording,
                    duration: $duration,
                );

                $requestMs = round(
                    (microtime(true) - $requestStartedAt) * 1000
                );

                $totalMs = round(
                    (microtime(true) - $startedAt) * 1000
                );

                Log::info(
                    'Captura directa HikConnect solicitada',
                    [
                        'recording_id' => $recording->id,

                        'recording_uuid' => $recording->uuid,

                        'camera_id' => $camera->id,

                        'stream_id' => $stream->id,

                        'capture_backend' => 'hikconnect-direct',

                        'request_ms' => $requestMs,

                        'total_ms' => $totalMs,
                    ]
                );

                return [

                    'success' => true,

                    'recording' => $result,

                    'capture_backend' => 'hikconnect-direct',

                    'activation_ms' => 0,

                    'recorder_request_ms' => $requestMs,

                    'total_ms' => $totalMs,

                ];
            } catch (RuntimeException $exception) {

                /*
                |--------------------------------------------------------------------------
                | Transmisión existente
                |--------------------------------------------------------------------------
                |
                | Solo utilizar MediaMTX cuando HikConnect confirma
                | que la transmisión ya está activa.
                |
                */

                if ($exception->getCode() !== 409) {

                    throw $exception;
                }

                Log::info(
                    'HikConnect activo: utilizando Recorder',
                    [
                        'recording_id' => $recording->id,

                        'camera_id' => $camera->id,

                        'stream_id' => $stream->id,
                    ]
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Captura mediante MediaMTX
        |--------------------------------------------------------------------------
        */

        $waitForPublisher =
            $device->usesHikConnect()
            || $device->usesEzviz()
            || $device->usesAutoRegister();

        $activationStartedAt = microtime(true);

        $alreadyReady = $this->streamService->isReady(
            $stream
        );

        if (! $alreadyReady) {

            if (! $this->streamService->startLive($stream)) {

                throw new RuntimeException(
                    'No se pudo activar la transmisión.'
                );
            }
        }

        $activationMs = round(
            (microtime(true) - $activationStartedAt) * 1000
        );

        $stream->refresh();

        if (blank($stream->mediamtx_path)) {

            throw new RuntimeException(
                'La transmisión no tiene una ruta MediaMTX.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar privacidad antes de solicitar captura
        |--------------------------------------------------------------------------
        */

        $camera->refresh();

        if (
            ! $this->activationService->isOperational($camera)
            || ! $stream->is_active
        ) {

            throw new RuntimeException(
                'La cámara fue desactivada antes de iniciar la captura.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Solicitar captura al motor Python
        |--------------------------------------------------------------------------
        */

        $requestStartedAt = microtime(true);

        $result = $this->recorderService->start(

            recordingId: $recording->uuid,

            streamPath: $stream->mediamtx_path,

            outputPath: $recording->file_path,

            duration: $duration,

            recordAudio: $recordAudio,

            waitForPublisher: $waitForPublisher,

        );

        $requestMs = round(
            (microtime(true) - $requestStartedAt) * 1000
        );

        $totalMs = round(
            (microtime(true) - $startedAt) * 1000
        );

        /*
        |--------------------------------------------------------------------------
        | Registrar métricas
        |--------------------------------------------------------------------------
        */

        Log::info('Captura solicitada a Atalaya Recorder', [

            'recording_id' => $recording->id,

            'recording_uuid' => $recording->uuid,

            'camera_id' => $camera->id,

            'stream_id' => $stream->id,

            'mediamtx_path' => $stream->mediamtx_path,

            'capture_backend' => 'mediamtx',

            'already_ready' => $alreadyReady,

            'wait_for_publisher' => $waitForPublisher,

            'activation_ms' => $activationMs,

            'recorder_request_ms' => $requestMs,

            'total_ms' => $totalMs,

        ]);

        return [

            'success' => true,

            'recording' => $result,

            'capture_backend' => 'mediamtx',

            'activation_ms' => $activationMs,

            'recorder_request_ms' => $requestMs,

            'total_ms' => $totalMs,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Consultar captura
    |--------------------------------------------------------------------------
    */

    public function status(
        Recording $recording
    ): ?array {

        return $this->recorderService->status(
            $recording->uuid
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Detener captura
    |--------------------------------------------------------------------------
    */

    public function stop(
        Recording $recording
    ): bool {

        return $this->recorderService->stop(
            $recording->uuid
        );
    }
}
