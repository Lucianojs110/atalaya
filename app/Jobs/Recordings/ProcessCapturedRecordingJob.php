<?php

namespace App\Jobs\Recordings;

use App\Models\Recording;
use App\Services\Cameras\CameraActivationService;
use App\Services\Recordings\RecordingExecutionService;
use App\Services\Recordings\RecordingStorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ProcessCapturedRecordingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $recordingId
    ) {
        $this->onConnection(
            config('recordings.queues.connection', 'database')
        );

        $this->onQueue(
            config(
                'recordings.queues.processing',
                'recording-processing'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reintentos
    |--------------------------------------------------------------------------
    */

    public function backoff(): array
    {
        return [15, 30, 60];
    }

    /*
    |--------------------------------------------------------------------------
    | Evitar procesamiento simultáneo
    |--------------------------------------------------------------------------
    */

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'captured-recording:' . $this->recordingId
            ))
                ->releaseAfter(15)
                ->expireAfter(360),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Procesar captura
    |--------------------------------------------------------------------------
    */

    public function handle(
        RecordingExecutionService $executionService,
        RecordingStorageService $storageService,
        CameraActivationService $activationService
    ): void {

        $recording = Recording::query()
            ->with([
                'camera.device.site',
            ])
            ->find($this->recordingId);

        if (! $recording) {
            return;
        }

        $metadata = $recording->metadata ?? [];

        if (
            ($metadata['capture_engine'] ?? null)
            !== 'atalaya-recorder'
        ) {
            return;
        }

        if (
            ($metadata['capture_status'] ?? null)
            !== 'captured'
        ) {
            return;
        }

        if (
            ($metadata['post_processing_status'] ?? null)
            === 'completed'
        ) {
            return;
        }

        if (
            $recording->isCompleted()
            || $recording->status === Recording::STATUS_FAILED
        ) {
            return;
        }

        $camera = $recording->camera;

        $job = \App\Models\RecordingJob::findOrFail(
            $recording->recording_job_id
        );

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

            $this->cancelProcessing();

            return;
        }

        try {

            /*
            |--------------------------------------------------------------------------
            | Marcar procesamiento
            |--------------------------------------------------------------------------
            */

            $recording->update([

                'status' => Recording::STATUS_PROCESSING,

                'metadata' => array_merge(
                    $metadata,
                    [
                        'post_processing_status' => 'processing',

                        'post_processing_started_at' =>
                        now()->toIso8601String(),

                        'post_processing_error' => null,
                    ]
                ),

            ]);

            /*
            |--------------------------------------------------------------------------
            | Resolver archivo local
            |--------------------------------------------------------------------------
            */

            $absolutePath = $storageService
                ->absoluteLocalPath(
                    $recording->file_path
                );

            if (
                ! is_file($absolutePath)
                || filesize($absolutePath) <= 0
            ) {

                throw new RuntimeException(
                    'El archivo capturado no está disponible.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Analizar video
            |--------------------------------------------------------------------------
            */

            $video = $executionService->probe(
                $absolutePath
            );

            $originalCodec = $metadata['original_codec']
                ?? $video['video_codec'];

            $converted = (bool) (
                $metadata['converted'] ?? false
            );

            /*
            |--------------------------------------------------------------------------
            | Convertir HEVC a H264
            |--------------------------------------------------------------------------
            |
            | Esta operación no bloquea las nuevas capturas.
            |
            */

            if (
                in_array(
                    $video['video_codec'],
                    ['hevc', 'h265'],
                    true
                )
            ) {

                $converted = $executionService
                    ->convertToH264($absolutePath);

                if ($converted) {

                    $video = $executionService->probe(
                        $absolutePath
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Generar miniatura
            |--------------------------------------------------------------------------
            */

            $thumbnailPath = $executionService
                ->generateThumbnail(
                    $recording->file_path,
                    $video['duration_ms']
                );

            /*
            |--------------------------------------------------------------------------
            | Verificar privacidad nuevamente
            |--------------------------------------------------------------------------
            */

            $camera->refresh();

            $job->refresh();

            if (
                ! $activationService->isOperational($camera)
                || $job->isStopRequested()
            ) {

                $this->cancelProcessing();

                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Resolver fechas de captura
            |--------------------------------------------------------------------------
            */

            $startedAt = Carbon::parse(
                $metadata['first_frame_at']
                    ?? $metadata['capture_started_at']
                    ?? $recording->started_at
            );

            $endedAt = Carbon::parse(
                $metadata['capture_ended_at']
                    ?? now()
            );

            $retentionDays = max(
                1,
                (int) (
                    $job->metadata['retention_days']
                    ?? config(
                        'recordings.event.retention_days',
                        7
                    )
                )
            );

            /*
            |--------------------------------------------------------------------------
            | Finalizar grabación
            |--------------------------------------------------------------------------
            */

            $completed = DB::transaction(function () use (
                $video,
                $thumbnailPath,
                $startedAt,
                $endedAt,
                $retentionDays,
                $originalCodec,
                $converted
            ) {

                $recording = Recording::query()
                    ->whereKey($this->recordingId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $job = \App\Models\RecordingJob::query()
                    ->whereKey($recording->recording_job_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $recording->isCompleted()
                    || $recording->status === Recording::STATUS_FAILED
                    || $job->isFinished()
                    || $job->isStopRequested()
                ) {
                    return false;
                }

                $recording->update([

                    'started_at' => $startedAt,

                    'thumbnail_path' => $thumbnailPath,

                    'video_codec' => $video['video_codec'],

                    'audio_codec' => $video['audio_codec'],

                    'width' => $video['width'],

                    'height' => $video['height'],

                    'fps' => $video['fps'],

                    'has_audio' => $video['has_audio'],

                    'expires_at' => $endedAt
                        ->copy()
                        ->addDays($retentionDays),

                    'metadata' => array_merge(
                        $recording->metadata ?? [],
                        [

                            'original_codec' => $originalCodec,

                            'converted' => $converted,

                            'local_available' => true,

                            'remote_available' => false,

                            'upload_status' => 'pending',

                            'post_processing_status' =>
                            'completed',

                            'post_processing_finished_at' =>
                            now()->toIso8601String(),

                            'post_processing_error' => null,

                        ]
                    ),

                ]);

                $recording->markCompleted(
                    $endedAt,
                    $video['size_bytes'],
                    $video['duration_ms']
                );

                $job->registerSegment(
                    $video['size_bytes']
                );

                $job->markCompleted();

                return true;
            });

            if (! $completed) {
                return;
            }

            try {

                UploadRecordingJob::dispatch(
                    $this->recordingId
                )->afterCommit();

                Log::info(
                    'Subida a R2 solicitada',
                    [
                        'recording_id' => $this->recordingId,
                    ]
                );

            } catch (Throwable $exception) {

                report($exception);

                Log::warning(
                    'No se pudo despachar la subida a R2',
                    [
                        'recording_id' => $this->recordingId,
                        'error' => $exception->getMessage(),
                    ]
                );
            }

            Log::info(
                'Procesamiento de captura completado',
                [

                    'recording_id' => $this->recordingId,

                    'camera_id' => $camera->id,

                    'duration_ms' => $video['duration_ms'],

                    'size_bytes' => $video['size_bytes'],

                    'converted' => $converted,

                ]
            );
        } catch (Throwable $exception) {

            $this->updateProcessingMetadata([

                'post_processing_status' => 'retrying',

                'post_processing_error' =>
                $exception->getMessage(),

            ]);

            throw $exception;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar metadata
    |--------------------------------------------------------------------------
    */

    protected function updateProcessingMetadata(
        array $values
    ): void {

        DB::transaction(function () use ($values) {

            $recording = Recording::query()
                ->whereKey($this->recordingId)
                ->lockForUpdate()
                ->first();

            if (
                ! $recording
                || $recording->isCompleted()
                || $recording->status === Recording::STATUS_FAILED
            ) {
                return;
            }

            $recording->update([

                'metadata' => array_merge(
                    $recording->metadata ?? [],
                    $values
                ),

            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar procesamiento
    |--------------------------------------------------------------------------
    */

    protected function cancelProcessing(): void
    {
        DB::transaction(function () {

            $recording = Recording::query()
                ->whereKey($this->recordingId)
                ->lockForUpdate()
                ->first();

            if (! $recording || $recording->isCompleted()) {
                return;
            }

            $recording->update([

                'metadata' => array_merge(
                    $recording->metadata ?? [],
                    [
                        'post_processing_status' => 'cancelled',
                        'post_processing_error' =>
                        'Cámara desactivada o grabación cancelada.',
                    ]
                ),

            ]);

            $recording->markFailed(
                'Procesamiento cancelado.'
            );

            $job = \App\Models\RecordingJob::query()
                ->whereKey($recording->recording_job_id)
                ->lockForUpdate()
                ->first();

            if ($job && ! $job->isFinished()) {

                $job->markCancelled();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Fallo definitivo
    |--------------------------------------------------------------------------
    */

    public function failed(
        ?Throwable $exception
    ): void {

        DB::transaction(function () use ($exception) {

            $recording = Recording::query()
                ->whereKey($this->recordingId)
                ->lockForUpdate()
                ->first();

            if (! $recording || $recording->isCompleted()) {
                return;
            }

            $error = $exception?->getMessage()
                ?? 'Error procesando la captura.';

            $recording->update([

                'metadata' => array_merge(
                    $recording->metadata ?? [],
                    [

                        'post_processing_status' => 'failed',

                        'post_processing_error' => $error,

                        'post_processing_failed_at' =>
                        now()->toIso8601String(),

                    ]
                ),

            ]);

            $recording->markFailed($error);

            $job = \App\Models\RecordingJob::query()
                ->whereKey($recording->recording_job_id)
                ->lockForUpdate()
                ->first();

            if ($job && ! $job->isFinished()) {

                $job->markFailed($error);
            }
        });
    }
}
