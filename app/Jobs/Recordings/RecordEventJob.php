<?php

namespace App\Jobs\Recordings;

use App\Models\Recording;
use App\Models\RecordingJob;
use App\Services\Cameras\CameraActivationService;
use App\Services\Recordings\RecordingCaptureService;
use App\Services\Recordings\RecordingExecutionService;
use App\Services\Recordings\RecordingStorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RecordEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1200;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $recordingJobId
    ) {
        $this->onConnection(
            config('recordings.queues.connection', 'database')
        );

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
        CameraActivationService $activationService,
        RecordingCaptureService $captureService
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

        /*
        |--------------------------------------------------------------------------
        | Respetar horario programado
        |--------------------------------------------------------------------------
        */

        if (
            $job->scheduled_at
            && $job->scheduled_at->isFuture()
        ) {

            $this->release(
                max(
                    1,
                    $job->scheduled_at->getTimestamp()
                        - now()->getTimestamp()
                )
            );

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

            $recordingSource = $metadata['recording_source']
                ?? 'live_stream';

            $ezvizPlayback =
                $recordingSource === 'sd_playback';

            $dahuaPlayback =
                $recordingSource === 'dvr_playback';

            $historicalPlayback =
                $ezvizPlayback || $dahuaPlayback;

            /*
            |--------------------------------------------------------------------------
            | Seleccionar motor de captura
            |--------------------------------------------------------------------------
            |
            | Live stream: Atalaya Recorder.
            | SD playback: servicio histórico EZVIZ.
            | DVR playback: servicio SDK Dahua.
            |
            */

            $useRecorder = ! $historicalPlayback;

            $playback = $metadata['playback'] ?? [];

            $playbackStartedAt = null;

            $playbackEndedAt = null;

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
            | Validar grabación histórica
            |--------------------------------------------------------------------------
            */

            if ($historicalPlayback) {

                if (
                    empty($playback['started_at'])
                    || empty($playback['ended_at'])
                ) {

                    throw new RuntimeException(
                        'La configuración de playback está incompleta.'
                    );
                }

                $playbackStartedAt = Carbon::parse(
                    $playback['started_at']
                )->utc();

                $playbackEndedAt = Carbon::parse(
                    $playback['ended_at']
                )->utc();

                $playbackDuration =
                    $playbackEndedAt->getTimestamp()
                    - $playbackStartedAt->getTimestamp();

                $maximumDuration = $dahuaPlayback
                    ? 600
                    : 300;

                if (
                    $playbackDuration <= 0
                    || $playbackDuration > $maximumDuration
                ) {

                    throw new RuntimeException(
                        "El intervalo histórico debe ser de hasta {$maximumDuration} segundos."
                    );
                }

                if ($playbackEndedAt->isFuture()) {

                    throw new RuntimeException(
                        'El intervalo histórico todavía no finalizó.'
                    );
                }

                $duration = $playbackDuration;
            }

            /*
            |--------------------------------------------------------------------------
            | Validar configuración EZVIZ
            |--------------------------------------------------------------------------
            */

            if ($ezvizPlayback) {

                if ($camera->device?->brand !== 'ezviz') {

                    throw new RuntimeException(
                        'La cámara no es compatible con playback EZVIZ.'
                    );
                }

                if (
                    empty($playback['account_id'])
                    || empty($playback['serial'])
                ) {

                    throw new RuntimeException(
                        'La configuración de playback EZVIZ está incompleta.'
                    );
                }

                $recordAudio = false;
            }

            /*
            |--------------------------------------------------------------------------
            | Validar configuración Dahua
            |--------------------------------------------------------------------------
            */

            if ($dahuaPlayback) {

                $device = $camera->device;

                if (
                    ! $device
                    || $device->brand !== 'dahua'
                    || ! $device->isAutoRegisterConfigured()
                ) {

                    throw new RuntimeException(
                        'El dispositivo no es compatible con playback Dahua.'
                    );
                }

                if (
                    (int) ($playback['device_id'] ?? 0)
                    !== (int) $device->id
                    || (int) ($playback['channel'] ?? 0)
                    !== (int) $camera->channel
                    || (int) $camera->channel < 1
                ) {

                    throw new RuntimeException(
                        'La configuración de playback Dahua no es válida.'
                    );
                }
            }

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

                'started_at' => $historicalPlayback
                    ? $playbackStartedAt
                    : now(),

                'file_path' => $path,

                'file_name' => basename($path),

                'container' => 'mp4',

                'size_bytes' => 0,

                'has_audio' => false,

                'status' => Recording::STATUS_RECORDING,

                'is_protected' => false,

                'metadata' => [

                    'capture_engine' => match (true) {

                        $dahuaPlayback => 'dahua-sdk',

                        $ezvizPlayback => 'legacy',

                        default => 'atalaya-recorder',
                    },

                    'capture_status' => $useRecorder
                        ? 'pending'
                        : null,

                    'storage_disk' =>
                    $storageService->localDisk(),

                    'upload_status' => 'waiting',

                    'upload_attempts' => 0,

                    'requested_duration_seconds' =>
                    $duration,

                    'event_id' => $job->device_event_id,

                    'simulation' =>
                    $metadata['simulation'] ?? false,

                    'recording_source' =>
                    $recordingSource,

                    'pre_event_seconds' =>
                    $historicalPlayback
                        ? ($metadata['pre_event_seconds'] ?? 0)
                        : 0,

                    'post_event_seconds' =>
                    $metadata['post_event_seconds']
                        ?? $duration,

                ],
            ]);

            /*
            |--------------------------------------------------------------------------
            | Marcar trabajo en ejecución
            |--------------------------------------------------------------------------
            */

            $job->markRunning(
                null,
                $dahuaPlayback
                    ? null
                    : $stream->mediamtx_path
            );

            /*
            |--------------------------------------------------------------------------
            | Captura asíncrona en vivo
            |--------------------------------------------------------------------------
            */

            if ($useRecorder) {

                $captureService->start(

                    recording: $recording,

                    stream: $stream,

                    duration: $duration,

                    recordAudio: $recordAudio,

                );

                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Recuperar grabación histórica EZVIZ
            |--------------------------------------------------------------------------
            */

            if ($ezvizPlayback) {

                Log::info(
                    'Recuperando grabación histórica EZVIZ',
                    [

                        'recording_job_id' => $job->id,

                        'camera_id' => $camera->id,

                        'event_id' => $job->device_event_id,

                        'account_id' =>
                        $playback['account_id'],

                        'serial' =>
                        $playback['serial'],

                        'started_at' =>
                        $playbackStartedAt->toIso8601String(),

                        'ended_at' =>
                        $playbackEndedAt->toIso8601String(),

                        'duration_seconds' => $duration,

                    ]
                );

                $result = $executionService->recordHistorical(

                    stream: $stream,

                    path: $path,

                    accountId: (int) $playback['account_id'],

                    serial: (string) $playback['serial'],

                    channel: (int) (
                        $playback['channel'] ?? 1
                    ),

                    startedAt: $playbackStartedAt,

                    endedAt: $playbackEndedAt,

                );

                /*
            |--------------------------------------------------------------------------
            | Recuperar grabación histórica Dahua
            |--------------------------------------------------------------------------
            */
            } elseif ($dahuaPlayback) {

                Log::info(
                    'Recuperando grabación histórica Dahua',
                    [

                        'recording_job_id' => $job->id,

                        'camera_id' => $camera->id,

                        'device_id' => $camera->device_id,

                        'event_id' => $job->device_event_id,

                        'channel' =>
                        $playback['channel'],

                        'started_at' =>
                        $playbackStartedAt->toIso8601String(),

                        'ended_at' =>
                        $playbackEndedAt->toIso8601String(),

                        'duration_seconds' => $duration,

                    ]
                );

                $result = $executionService->recordDahuaHistorical(

                    stream: $stream,

                    path: $path,

                    channel: (int) $playback['channel'],

                    startedAt: $playbackStartedAt,

                    endedAt: $playbackEndedAt,

                    recordAudio: $recordAudio,

                );
            } else {

                /*
                |--------------------------------------------------------------------------
                | Grabación tradicional mediante FFmpeg
                |--------------------------------------------------------------------------
                */

                $result = $executionService->record(

                    $stream,

                    $path,

                    $duration,

                    $recordAudio

                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar resultado
            |--------------------------------------------------------------------------
            */

            if (! ($result['success'] ?? false)) {

                throw new RuntimeException(
                    $result['error']
                        ?? 'No se pudo completar la grabación.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar cancelación de descarga histórica
            |--------------------------------------------------------------------------
            */

            if ($historicalPlayback) {

                $job->refresh();

                $camera->refresh();

                if (
                    ! $activationService->isOperational($camera)
                    || $job->isStopRequested()
                ) {

                    @unlink(
                        $storageService->absoluteLocalPath($path)
                    );

                    if (! empty($result['thumbnail_path'])) {

                        @unlink(
                            $storageService->absoluteLocalPath(
                                $result['thumbnail_path']
                            )
                        );
                    }

                    $recording->markFailed(
                        'Grabación histórica cancelada.'
                    );

                    $job->markCancelled();

                    return;
                }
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
                $retentionDays,
                $recordingSource
            ) {

                $recording->update([

                    'thumbnail_path' =>
                    $result['thumbnail_path'] ?? null,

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

                            'recording_source' =>
                            $recordingSource,

                            'original_codec' =>
                            $result['original_codec'] ?? null,

                            'converted' =>
                            $result['converted'] ?? false,

                            'playback_id' =>
                            $result['playback_id'] ?? null,

                            'playback_elapsed_seconds' =>
                            $result['elapsed_seconds'] ?? null,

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
        */

        Log::info(
            'Grabación por evento completada',
            [

                'recording_job_id' => $job->id,

                'recording_id' => $recording->id,

                'event_id' => $job->device_event_id,

                'camera_id' => $camera->id,

                'recording_source' => $recordingSource,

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
