<?php

namespace App\Services\Recordings;

use App\Jobs\Recordings\ProcessCapturedRecordingJob;
use App\Models\Recording;
use App\Models\RecordingJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RecorderCallbackService
{
    /*
    |--------------------------------------------------------------------------
    | Recibir resultado de captura
    |--------------------------------------------------------------------------
    */

    public function handle(array $data): array
    {
        return DB::transaction(function () use ($data) {

            $recording = Recording::query()
                ->where('uuid', $data['recording_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $job = RecordingJob::query()
                ->whereKey($recording->recording_job_id)
                ->lockForUpdate()
                ->firstOrFail();

            $metadata = $recording->metadata ?? [];

            /*
            |--------------------------------------------------------------------------
            | Verificar motor
            |--------------------------------------------------------------------------
            */

            if (
                ($metadata['capture_engine'] ?? null)
                !== 'atalaya-recorder'
            ) {

                throw ValidationException::withMessages([
                    'recording_id' =>
                    'La grabación no pertenece al motor Recorder.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Evitar callbacks duplicados
            |--------------------------------------------------------------------------
            */

            if (! empty($metadata['capture_finished_at'])) {

                if (
                    ($metadata['capture_status'] ?? null)
                    === 'captured'
                    && ($metadata['post_processing_status'] ?? null)
                    === 'pending'
                    && ! $job->isFinished()
                    && ! $job->isStopRequested()
                ) {

                    $this->dispatchProcessing(
                        $recording->id
                    );
                }

                return [

                    'success' => true,

                    'status' => 'duplicate',

                    'recording_id' => $recording->id,

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Validar estado
            |--------------------------------------------------------------------------
            */

            if ($recording->isCompleted() || $job->isFinished()) {

                return [

                    'success' => true,

                    'status' => 'ignored',

                    'recording_id' => $recording->id,

                    'reason' => 'already_finished',

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Validar archivo capturado
            |--------------------------------------------------------------------------
            */

            if ($data['status'] === 'captured') {

                $expectedPath = '/recordings/'
                    . ltrim($recording->file_path, '/');

                if (
                    ($data['output_path'] ?? null)
                    !== $expectedPath
                ) {

                    throw ValidationException::withMessages([
                        'output_path' =>
                        'La ruta de captura no coincide.',
                    ]);
                }

                if (
                    (int) $data['frames'] <= 0
                    || (int) $data['size_bytes'] <= 0
                ) {

                    throw ValidationException::withMessages([
                        'frames' =>
                        'La captura no contiene video válido.',
                    ]);
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Registrar información de captura
            |--------------------------------------------------------------------------
            */

            $metadata = array_merge($metadata, [

                'capture_status' =>
                $data['status'],

                'capture_started_at' =>
                $data['started_at'] ?? null,

                'first_frame_at' =>
                $data['first_frame_at'] ?? null,

                'capture_ended_at' =>
                $data['ended_at'],

                'capture_finished_at' =>
                now()->toIso8601String(),

                'capture_frames' =>
                (int) $data['frames'],

                'capture_duration_seconds' =>
                (float) $data['captured_seconds'],

                'capture_requested_duration' =>
                (int) $data['requested_duration'],

                'capture_size_bytes' =>
                (int) $data['size_bytes'],

                'capture_error' =>
                $data['error'] ?? null,

                'post_processing_status' => 'pending',

            ]);

            /*
            |--------------------------------------------------------------------------
            | Procesar cancelación
            |--------------------------------------------------------------------------
            */

            if (
                $data['status'] === 'cancelled'
                || $job->isStopRequested()
            ) {

                $metadata['post_processing_status'] =
                    'cancelled';

                $recording->update([
                    'metadata' => $metadata,
                ]);

                $recording->markFailed(
                    'Captura cancelada.'
                );

                $job->markCancelled();

                return [

                    'success' => true,

                    'status' => 'cancelled',

                    'recording_id' => $recording->id,

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Procesar error de captura
            |--------------------------------------------------------------------------
            */

            if ($data['status'] === 'failed') {

                $error = $data['error']
                    ?? 'El motor no pudo completar la captura.';

                $metadata['post_processing_status'] =
                    'skipped';

                $recording->update([
                    'metadata' => $metadata,
                ]);

                $recording->markFailed($error);

                $job->markFailed($error);

                Log::warning(
                    'Atalaya Recorder capture failed',
                    [

                        'recording_id' => $recording->id,

                        'camera_id' => $recording->camera_id,

                        'error' => $error,

                    ]
                );

                return [

                    'success' => true,

                    'status' => 'failed',

                    'recording_id' => $recording->id,

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Captura finalizada correctamente
            |--------------------------------------------------------------------------
            */

            $recording->update([

                'status' => Recording::STATUS_PROCESSING,

                'size_bytes' => (int) $data['size_bytes'],

                'metadata' => $metadata,

            ]);

            /*
            |--------------------------------------------------------------------------
            | Despachar procesamiento independiente
            |--------------------------------------------------------------------------
            */

            $this->dispatchProcessing(
                $recording->id
            );

            Log::info(
                'Atalaya Recorder capture received',
                [

                    'recording_id' => $recording->id,

                    'camera_id' => $recording->camera_id,

                    'frames' => $data['frames'],

                    'captured_seconds' =>
                    $data['captured_seconds'],

                    'first_frame_at' =>
                    $data['first_frame_at'] ?? null,

                ]
            );

            return [

                'success' => true,

                'status' => 'accepted',

                'recording_id' => $recording->id,

                'capture_status' => 'captured',

            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Despachar procesamiento después de confirmar la transacción
    |--------------------------------------------------------------------------
    */

    protected function dispatchProcessing(
        int $recordingId
    ): void {

        ProcessCapturedRecordingJob::dispatch(
            $recordingId
        )->afterCommit();
    }
}
