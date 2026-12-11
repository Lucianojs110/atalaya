<?php

namespace App\Jobs\Recordings;

use App\Models\Recording;
use App\Models\RecordingJob;
use App\Services\Cameras\CameraActivationService;
use App\Services\Recordings\RecordingExecutionService;
use App\Services\Recordings\RecordingStorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RecordEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 420;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $recordingJobId
    ) {
        $this->onQueue(
            config('recordings.queues.recordings', 'recordings')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Tiempo entre reintentos
    |--------------------------------------------------------------------------
    */

    public function backoff(): array
    {
        return [15, 30, 60];
    }

    /*
    |--------------------------------------------------------------------------
    | Ejecutar grabación
    |--------------------------------------------------------------------------
    */

    public function handle(
        RecordingExecutionService $executionService,
        RecordingStorageService $storageService,
        CameraActivationService $activationService
    ): void {

        $job = RecordingJob::query()
            ->with([
                'camera.device.site',
                'cameraStream',
                'recordingPolicy',
                'storageLocation',
                'deviceEvent',
            ])
            ->findOrFail($this->recordingJobId);

        /*
        |--------------------------------------------------------------------------
        | Evitar ejecuciones duplicadas
        |--------------------------------------------------------------------------
        */

        if ($job->isFinished()) {
            return;
        }

        if (! $job->markStarting()) {
            return;
        }

        $recording = null;

        try {

            $camera = $job->camera;

            $stream = $job->cameraStream;

            /*
            |--------------------------------------------------------------------------
            | Validar cámara y privacidad
            |--------------------------------------------------------------------------
            */

            if (
                ! $camera
                || ! $activationService->isOperational($camera)
                || $job->isStopRequested()
            ) {
                $job->markCancelled();

                return;
            }

            if (
                ! $stream
                || ! $stream->is_active
                || (int) $stream->camera_id !== (int) $camera->id
            ) {
                throw new RuntimeException(
                    'El stream de grabación no está disponible.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Configuración de grabación
            |--------------------------------------------------------------------------
            */

            $metadata = $job->metadata ?? [];

            $duration = max(
                1,
                (int) (
                    $metadata['duration_seconds']
                    ?? config(
                        'recordings.event.duration_seconds',
                        30
                    )
                )
            );

            $recordAudio = (bool) (
                $metadata['record_audio'] ?? false
            );

            $retentionDays = max(
                1,
                (int) (
                    $metadata['retention_days']
                    ?? config(
                        'recordings.event.retention_days',
                        7
                    )
                )
            );

            /*
            |--------------------------------------------------------------------------
            | Generar ruta de almacenamiento
            |--------------------------------------------------------------------------
            */

            $path = $storageService->generatePath(
                $camera
            );

            /*
            |--------------------------------------------------------------------------
            | Crear registro de grabación
            |--------------------------------------------------------------------------
            */

            $recording = Recording::create([

                'camera_id' => $camera->id,

                'camera_stream_id' => $stream->id,

                'storage_location_id' =>
                $job->storage_location_id,

                'recording_policy_id' =>
                $job->recording_policy_id,

                'recording_job_id' => $job->id,

                'type' => Recording::TYPE_EVENT,

                'engine' => RecordingJob::ENGINE_FFMPEG,

                'started_at' => now(),

                'file_path' => $path,

                'file_name' => basename($path),

                'container' => 'mp4',

                'size_bytes' => 0,

                'has_audio' => false,

                'status' => Recording::STATUS_RECORDING,

                'is_protected' => false,

                'metadata' => [

                    'storage_disk' =>
                    $storageService->localDisk(),

                    'upload_status' => 'waiting',

                    'upload_attempts' => 0,

                    'requested_duration_seconds' =>
                    $duration,

                    'event_id' => $job->device_event_id,

                    'simulation' =>
                    $metadata['simulation'] ?? false,

                ],
            ]);

            /*
            |--------------------------------------------------------------------------
            | Marcar trabajo en ejecución
            |--------------------------------------------------------------------------
            */

            $job->markRunning(
                null,
                $stream->mediamtx_path
            );

            /*
            |--------------------------------------------------------------------------
            | Ejecutar FFmpeg
            |--------------------------------------------------------------------------
            */

            $result = $executionService->record(
                $stream,
                $path,
                $duration,
                $recordAudio
            );

            if (! ($result['success'] ?? false)) {

                throw new RuntimeException(
                    $result['error']
                        ?? 'No se pudo completar la grabación.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Finalizar grabación local
            |--------------------------------------------------------------------------
            */

            DB::transaction(function () use (
                $job,
                $recording,
                $result,
                $retentionDays
            ) {

                $recording->update([

                    'thumbnail_path' => $result['thumbnail_path'] ?? null,

                    'started_at' =>
                    $result['started_at'],

                    'video_codec' =>
                    $result['video_codec'],

                    'audio_codec' =>
                    $result['audio_codec'],

                    'width' =>
                    $result['width'],

                    'height' =>
                    $result['height'],

                    'fps' =>
                    $result['fps'],

                    'has_audio' =>
                    $result['has_audio'],

                    'expires_at' =>
                    $result['ended_at']
                        ->copy()
                        ->addDays($retentionDays),

                    'metadata' => array_merge(
                        $recording->metadata ?? [],
                        [

                            'storage_disk' =>
                            $result['disk'],

                            'upload_status' => 'pending',

                            'upload_attempts' => 0,

                            'interrupted' =>
                            $result['interrupted'] ?? false,

                            'local_available' => true,

                            'remote_available' => false,

                        ]
                    ),
                ]);

                $recording->markCompleted(
                    $result['ended_at'],
                    $result['size_bytes'],
                    $result['duration_ms']
                );

                $job->registerSegment(
                    $result['size_bytes']
                );

                $job->markCompleted();
            });
        } catch (Throwable $exception) {

            report($exception);

            /*
            |--------------------------------------------------------------------------
            | Registrar error de grabación
            |--------------------------------------------------------------------------
            */

            if ($recording) {

                $recording->refresh();

                if (! $recording->isCompleted()) {

                    $recording->markFailed(
                        $exception->getMessage()
                    );
                }
            }

            $job->refresh();

            // No modificar trabajos ya finalizados.

            if ($job->isFinished()) {
                return;
            }

            /*
            |--------------------------------------------------------------------------
            | No reintentar cámaras desactivadas
            |--------------------------------------------------------------------------
            */

            $camera = $job->camera()->first();

            if (
                ! $camera
                || ! $activationService->isOperational($camera)
                || $job->isStopRequested()
            ) {

                $job->markCancelled();

                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Programar reintento
            |--------------------------------------------------------------------------
            */

            if ($job->canRetry()) {

                $job->scheduleRetry(
                    15,
                    $exception->getMessage()
                );
            } else {

                $job->markFailed(
                    $exception->getMessage()
                );
            }

            throw $exception;
        }

        /*
        |--------------------------------------------------------------------------
        | Grabación completada
        |--------------------------------------------------------------------------
        |
        | A partir de este punto la grabación está
        | finalizada y registrada en la base de datos.
        |
        | Ningún error de almacenamiento remoto debe
        | provocar una nueva grabación.
        |
        */

        Log::info(
            'Grabación por evento completada',
            [
                'recording_job_id' => $job->id,

                'recording_id' => $recording->id,

                'event_id' => $job->device_event_id,

                'camera_id' => $camera->id,

                'duration_ms' => $result['duration_ms'],

                'size_bytes' => $result['size_bytes'],

                'path' => $path,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Solicitar subida a Cloudflare R2
        |--------------------------------------------------------------------------
        */

        try {

            UploadRecordingJob::dispatch(
                $recording->id
            )->afterCommit();

            Log::info(
                'Subida de grabación solicitada',
                [
                    'recording_id' => $recording->id,

                    'camera_id' => $camera->id,

                    'destination_disk' =>
                    $storageService->remoteDisk(),
                ]
            );
        } catch (Throwable $exception) {

            report($exception);

            /*
            |--------------------------------------------------------------------------
            | Conservar grabación local
            |--------------------------------------------------------------------------
            |
            | Si falla el despacho, mantenemos el video
            | disponible y pendiente de subida.
            |
            | No eliminamos el archivo.
            | No modificamos el estado COMPLETED.
            | No volvemos a ejecutar FFmpeg.
            |
            */

            Log::warning(
                'No se pudo solicitar la subida a R2',
                [
                    'recording_id' => $recording->id,

                    'camera_id' => $camera->id,

                    'exception' => get_class($exception),
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Fallo definitivo del worker
    |--------------------------------------------------------------------------
    */

    public function failed(
        ?Throwable $exception
    ): void {

        $job = RecordingJob::find(
            $this->recordingJobId
        );

        if (! $job || $job->isFinished()) {
            return;
        }

        $error = $exception?->getMessage()
            ?? 'El worker de grabación finalizó inesperadamente.';

        DB::transaction(function () use (
            $job,
            $error
        ) {

            $lockedJob = RecordingJob::query()
                ->whereKey($job->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedJob || $lockedJob->isFinished()) {
                return;
            }

            $lockedJob->markFailed($error);

            $lockedJob->recordings()
                ->whereIn('status', [
                    Recording::STATUS_RECORDING,
                    Recording::STATUS_PROCESSING,
                ])
                ->update([
                    'status' => Recording::STATUS_FAILED,

                    'error_message' => $error,
                ]);
        });

        Log::error(
            'Error definitivo de grabación por evento',
            [
                'recording_job_id' => $job->id,

                'camera_id' => $job->camera_id,

                'error' => $error,
            ]
        );
    }
}
