<?php

namespace App\Services\Recordings;

use App\Models\Camera;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RecordingStorageService
{
    /*
    |--------------------------------------------------------------------------
    | Discos de almacenamiento
    |--------------------------------------------------------------------------
    */

    public function localDisk(): string
    {
        return config(
            'recordings.storage.temporary_disk',
            'local'
        );
    }

    public function remoteDisk(): string
    {
        return config(
            'recordings.storage.destination_disk',
            'r2'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Generar ruta de grabación
    |--------------------------------------------------------------------------
    */

    public function generatePath(
        Camera $camera,
        ?string $uuid = null
    ): string {
        $uuid ??= (string) Str::uuid();

        $siteId = $camera->device?->site_id;

        if (! $siteId) {
            throw new RuntimeException(
                'La cámara no tiene una instalación asociada.'
            );
        }

        $date = now()->format('Y/m/d');

        return "recordings/site_{$siteId}/camera_{$camera->id}/{$date}/{$uuid}.mp4";
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar archivo local
    |--------------------------------------------------------------------------
    */

    public function prepareLocalPath(
        string $path
    ): string {
        $disk = Storage::disk(
            $this->localDisk()
        );

        $directory = dirname($path);

        if (! $disk->directoryExists($directory)) {

            if (! $disk->makeDirectory($directory)) {
                throw new RuntimeException(
                    'No se pudo crear el directorio de grabaciones.'
                );
            }
        }

        return $disk->path($path);
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener ruta absoluta local
    |--------------------------------------------------------------------------
    */

    public function absoluteLocalPath(
        string $path
    ): string {
        return Storage::disk(
            $this->localDisk()
        )->path($path);
    }

    /*
    |--------------------------------------------------------------------------
    | Verificar archivo local
    |--------------------------------------------------------------------------
    */

    public function localExists(
        string $path
    ): bool {
        return Storage::disk(
            $this->localDisk()
        )->exists($path);
    }

    public function localSize(
        string $path
    ): int {
        if (! $this->localExists($path)) {
            return 0;
        }

        return Storage::disk(
            $this->localDisk()
        )->size($path);
    }

    /*
    |--------------------------------------------------------------------------
    | Verificar archivo remoto
    |--------------------------------------------------------------------------
    */

    public function remoteExists(
        string $path
    ): bool {
        try {

            return Storage::disk(
                $this->remoteDisk()
            )->exists($path);
        } catch (Throwable) {

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Subir grabación a R2
    |--------------------------------------------------------------------------
    |
    | Este método nunca elimina el archivo local.
    |
    */

    public function upload(string $path): array
    {
        $handle = null;

        try {

            if (! $this->localExists($path)) {
                throw new RuntimeException(
                    'El archivo local no existe.'
                );
            }

            $localSize = $this->localSize($path);

            if ($localSize <= 0) {
                throw new RuntimeException(
                    'El archivo local está vacío.'
                );
            }

            $remote = Storage::disk(
                $this->remoteDisk()
            );

            $handle = Storage::disk(
                $this->localDisk()
            )->readStream($path);

            if (! is_resource($handle)) {
                throw new RuntimeException(
                    'No se pudo abrir la grabación local.'
                );
            }

            $uploaded = $remote->put(
                $path,
                $handle,
                [
                    'visibility' => 'private',
                    'ContentType' => 'video/mp4',
                ]
            );

            if (! $uploaded) {
                throw new RuntimeException(
                    'No se pudo subir la grabación.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar archivo remoto
            |--------------------------------------------------------------------------
            */

            if (! $remote->exists($path)) {
                throw new RuntimeException(
                    'El archivo remoto no está disponible.'
                );
            }

            $remoteSize = $remote->size($path);

            if ($remoteSize !== $localSize) {
                throw new RuntimeException(
                    'El tamaño remoto no coincide con el archivo local.'
                );
            }

            return [
                'success' => true,
                'disk' => $this->remoteDisk(),
                'path' => $path,
                'size_bytes' => $remoteSize,
                'error' => null,
            ];
        } catch (Throwable $exception) {

            report($exception);

            return [
                'success' => false,
                'disk' => $this->localDisk(),
                'path' => $path,
                'size_bytes' => $this->localSize($path),
                'error' => $exception->getMessage(),
            ];
        } finally {

            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar copia local
    |--------------------------------------------------------------------------
    |
    | Solo debe ejecutarse después de confirmar la subida
    | y actualizar la ubicación en la base de datos.
    |
    */

    public function deleteLocalAfterUpload(
        string $path
    ): bool {
        if (! config(
            'recordings.storage.delete_local_after_upload',
            true
        )) {
            return false;
        }

        if (! $this->localExists($path)) {
            return true;
        }

        try {

            $remote = Storage::disk(
                $this->remoteDisk()
            );

            if (! $remote->exists($path)) {
                return false;
            }

            $localSize = $this->localSize($path);

            if (
                $localSize <= 0
                || $remote->size($path) !== $localSize
            ) {
                return false;
            }

            return Storage::disk(
                $this->localDisk()
            )->delete($path);
        } catch (Throwable $exception) {

            report($exception);

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Generar URL temporal de R2
    |--------------------------------------------------------------------------
    */

    public function temporaryRemoteUrl(
        string $path
    ): string {
        return Storage::disk(
            $this->remoteDisk()
        )->temporaryUrl(
            $path,
            now()->addMinutes(
                config(
                    'recordings.playback.temporary_url_minutes',
                    15
                )
            )
        );
    }
}
