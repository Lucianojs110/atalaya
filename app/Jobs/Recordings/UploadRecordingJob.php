<?php

namespace App\Jobs\Recordings;

use App\Models\Recording;
use App\Models\StorageLocation;
use App\Services\Recordings\RecordingStorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class UploadRecordingJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $recordingId
    ) {
        $this->onConnection(
            config('recordings.queues.connection', 'database')
        );

        $this->onQueue(
            config('recordings.queues.uploads', 'uploads')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reintentos
    |--------------------------------------------------------------------------
    */

    public function backoff(): array
    {
        return [30, 60, 120, 300, 600];
    }

    /*
    |--------------------------------------------------------------------------
    | Evitar subidas simultáneas
    |--------------------------------------------------------------------------
    */

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'recording-upload:' . $this->recordingId
            ))
                ->dontRelease()
                ->expireAfter(600),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Ejecutar subida
    |--------------------------------------------------------------------------
    */

    public function handle(
        RecordingStorageService $storageService
    ): void {

        $recording = Recording::query()
            ->find($this->recordingId);

        if (! $recording || ! $recording->isAvailable()) {
            return;
        }

        $metadata = $recording->metadata ?? [];

        /*
        |--------------------------------------------------------------------------
        | Evitar subir grabaciones vencidas
        |--------------------------------------------------------------------------
        */

        if ($recording->isExpired()) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Grabación ya subida
        |--------------------------------------------------------------------------
        */

        if (
            ($metadata['upload_status'] ?? null) === 'uploaded'
            && ($metadata['remote_available'] ?? false)
        ) {
            return;
        }

        $path = $recording->file_path;

        try {

            /*
            |--------------------------------------------------------------------------
            | Verificar archivo local
            |--------------------------------------------------------------------------
            */

            if (
                blank($path)
                || ! $storageService->localExists($path)
            ) {
                throw new RuntimeException(
                    'El archivo local no está disponible.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Resolver almacenamiento remoto
            |--------------------------------------------------------------------------
            */

            $remoteStorage = StorageLocation::query()
                ->active()
                ->where('driver', StorageLocation::DRIVER_S3)
                ->where('disk', $storageService->remoteDisk())
                ->orderByDesc('is_default')
                ->first();

            if (! $remoteStorage) {
                throw new RuntimeException(
                    'El almacenamiento R2 no está configurado.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Registrar inicio de subida
            |--------------------------------------------------------------------------
            */

            $this->updateMetadata($recording->id, [

                'upload_status' => 'uploading',

                'upload_attempts' =>
                (int) ($metadata['upload_attempts'] ?? 0) + 1,

                'upload_started_at' =>
                now()->toIso8601String(),

                'upload_error' => null,

                'local_available' => true,

            ]);

            /*
            |--------------------------------------------------------------------------
            | Subir archivo
            |--------------------------------------------------------------------------
            */

            $result = $storageService->upload($path);

            if (! ($result['success'] ?? false)) {

                throw new RuntimeException(
                    $result['error']
                        ?? 'No se pudo subir la grabación a R2.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Confirmar almacenamiento remoto
            |--------------------------------------------------------------------------
            */

            $confirmed = DB::transaction(function () use (
                $recording,
                $remoteStorage,
                $result,
                $path
            ) {

                $locked = Recording::query()
                    ->whereKey($recording->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    ! $locked->isAvailable()
                    || $locked->isExpired()
                    || $locked->file_path !== $path
                ) {
                    return false;
                }

                $locked->update([

                    'storage_location_id' =>
                    $remoteStorage->id,

                    'size_bytes' =>
                    $result['size_bytes'],

                    'metadata' => array_merge(
                        $locked->metadata ?? [],
                        [

                            'storage_disk' =>
                            $result['disk'],

                            'upload_status' => 'uploaded',

                            'uploaded_at' =>
                            now()->toIso8601String(),

                            'upload_error' => null,

                            'remote_available' => true,

                            'local_available' => true,

                        ]
                    ),

                ]);

                return true;
            });

            if (! $confirmed) {
                return;
            }
        } catch (Throwable $exception) {

            /*
            |--------------------------------------------------------------------------
            | Error de subida
            |--------------------------------------------------------------------------
            |
            | La grabación continúa disponible localmente.
            | No modificamos su estado COMPLETED.
            |
            */

            $this->updateMetadata($recording->id, [

                'upload_status' => 'retrying',

                'upload_error' =>
                'No se pudo completar la subida a R2.',

                'last_upload_attempt_at' =>
                now()->toIso8601String(),

                'local_available' =>
                filled($path)
                    && $storageService->localExists($path),

            ]);

            Log::warning(
                'Error al subir grabación a R2',
                [
                    'recording_id' => $recording->id,
                    'attempt' => $this->attempts(),
                    'exception' => get_class($exception),
                ]
            );

            throw $exception;
        }

        /*
        |--------------------------------------------------------------------------
        | Eliminar copia local
        |--------------------------------------------------------------------------
        |
        | Solo después de confirmar R2 y persistir
        | correctamente la ubicación remota.
        |
        */

        try {

            $deleted = $storageService
                ->deleteLocalAfterUpload($path);

            $this->updateMetadata($recording->id, [

                'local_available' =>
                $storageService->localExists($path),

                'local_deleted_at' => $deleted
                    ? now()->toIso8601String()
                    : null,

            ]);
        } catch (Throwable $exception) {

            // Un fallo de limpieza no invalida la subida.

            report($exception);
        }

        Log::info(
            'Grabación almacenada en R2',
            [
                'recording_id' => $recording->id,
                'camera_id' => $recording->camera_id,
                'path' => $path,
                'size_bytes' => $result['size_bytes'],
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar metadata de forma segura
    |--------------------------------------------------------------------------
    */

    protected function updateMetadata(
        int $recordingId,
        array $values
    ): void {

        DB::transaction(function () use (
            $recordingId,
            $values
        ) {

            $recording = Recording::query()
                ->whereKey($recordingId)
                ->lockForUpdate()
                ->first();

            if (! $recording) {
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
    | Fallo definitivo de subida
    |--------------------------------------------------------------------------
    */

    public function failed(
        ?Throwable $exception
    ): void {

        $recording = Recording::find(
            $this->recordingId
        );

        if (! $recording) {
            return;
        }

        $metadata = $recording->metadata ?? [];

        if (
            ($metadata['upload_status'] ?? null) === 'uploaded'
        ) {
            return;
        }

        $this->updateMetadata($recording->id, [

            'upload_status' => 'failed',

            'upload_error' =>
            'Se agotaron los intentos de subida a R2.',

            'upload_failed_at' =>
            now()->toIso8601String(),

        ]);

        Log::warning(
            'Grabación pendiente de almacenamiento remoto',
            [
                'recording_id' => $recording->id,
                'camera_id' => $recording->camera_id,
            ]
        );

        // Nunca eliminar el archivo local.
        // Nunca marcar la grabación como fallida.
    }
}
