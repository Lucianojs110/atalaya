<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\DeviceEvent;
use App\Models\Recording;
use App\Models\StorageLocation;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MediaController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Usuario autenticado
    |--------------------------------------------------------------------------
    */

    protected function actor(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        abort_unless(
            $user->hasAnyRole([
                'super_admin',
                'installer',
                'operator',
                'customer',
                'viewer',
            ]),
            403
        );

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver grabación autorizada
    |--------------------------------------------------------------------------
    */

    protected function resolveRecording(
        string $uuid
    ): Recording {
        return Recording::query()
            ->accessibleBy($this->actor())
            ->available()
            ->where(function ($query) {

                $query->where('is_protected', true)
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->whereHas('camera.device.site', function ($query) {

                $query->where('is_active', true);
            })
            ->with([
                'camera.device.site',
                'storageLocation',
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver evento autorizado
    |--------------------------------------------------------------------------
    */

    protected function resolveEvent(
        string $uuid
    ): DeviceEvent {
        return DeviceEvent::query()
            ->accessibleBy($this->actor())
            ->whereHas('device.site', function ($query) {

                $query->where('is_active', true);
            })
            ->with([
                'camera',
                'device.site',
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver almacenamiento
    |--------------------------------------------------------------------------
    */
    protected function resolveDisk(
        StorageLocation $location
    ): FilesystemAdapter {

        if ($location->isLocal()) {

            if (filled($location->root_path)) {

                return Storage::build([
                    'driver' => 'local',
                    'root' => $location->root_path,
                    'throw' => true,
                ]);
            }

            $disk = $location->disk ?: 'local';

            abort_unless(
                config("filesystems.disks.{$disk}.driver") === 'local',
                503,
                'Almacenamiento local no disponible.'
            );

            return Storage::disk($disk);
        }

        if ($location->driver === StorageLocation::DRIVER_S3) {

            /*
        |--------------------------------------------------------------------------
        | Utilizar disco configurado en Laravel
        |--------------------------------------------------------------------------
        */

            $disk = $location->disk;

            if (
                filled($disk)
                && config("filesystems.disks.{$disk}.driver") === 's3'
            ) {

                return Storage::disk($disk);
            }

            /*
        |--------------------------------------------------------------------------
        | Almacenamiento S3 personalizado
        |--------------------------------------------------------------------------
        */

            $settings = $location->settings ?? [];

            return Storage::build([

                'driver' => 's3',

                'key' => $location->access_key,

                'secret' => $location->secret_key,

                'region' => $location->region ?: 'auto',

                'bucket' => $location->bucket,

                'endpoint' => $location->endpoint,

                'root' => trim(
                    $location->root_path ?? '',
                    '/'
                ),

                'use_path_style_endpoint' => (bool) (
                    $settings['use_path_style_endpoint'] ?? false
                ),

                'throw' => true,

            ]);
        }

        abort(503, 'Almacenamiento no compatible.');
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar ruta privada
    |--------------------------------------------------------------------------
    */

    protected function normalizePath(
        string $path
    ): string {
        $path = str_replace('\\', '/', $path);

        abort_if(
            blank($path)
                || str_contains($path, "\0")
                || str_starts_with($path, '/')
                || preg_match('/^[a-zA-Z]:/', $path)
                || str_contains($path, '://'),
            404
        );

        foreach (explode('/', $path) as $segment) {

            abort_if(
                in_array($segment, ['..', '.', ''], true),
                404
            );
        }

        return $path;
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver archivo local
    |--------------------------------------------------------------------------
    */

    protected function resolveLocalFile(
        FilesystemAdapter $disk,
        string $path
    ): string {

        $path = $this->normalizePath($path);

        $root = realpath(
            $disk->path('')
        );

        $file = realpath(
            $disk->path($path)
        );

        abort_unless(
            $root && $file && is_file($file),
            404,
            'Archivo no encontrado.'
        );

        $prefix = rtrim(
            $root,
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR;

        $comparisonFile = $file;

        if (DIRECTORY_SEPARATOR === '\\') {

            $prefix = strtolower($prefix);

            $comparisonFile = strtolower($file);
        }

        abort_unless(
            str_starts_with($comparisonFile, $prefix),
            404
        );

        abort_unless(is_readable($file), 404);

        return $file;
    }

    /*
    |--------------------------------------------------------------------------
    | Tipo de contenido de video
    |--------------------------------------------------------------------------
    */

    protected function videoMimeType(
        Recording $recording
    ): string {
        return match (strtolower($recording->container ?? '')) {

            'mp4', 'fmp4' => 'video/mp4',

            'mpegts', 'ts' => 'video/mp2t',

            'webm' => 'video/webm',

            'mkv', 'matroska' => 'video/x-matroska',

            default => 'application/octet-stream',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Tipo de contenido de imagen
    |--------------------------------------------------------------------------
    */

    protected function imageMimeType(
        string $path
    ): string {
        $extension = strtolower(
            pathinfo($path, PATHINFO_EXTENSION)
        );

        return match ($extension) {

            'jpg', 'jpeg' => 'image/jpeg',

            'png' => 'image/png',

            'webp' => 'image/webp',

            'gif' => 'image/gif',

            default => abort(
                415,
                'Formato de imagen no compatible.'
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Encabezados privados
    |--------------------------------------------------------------------------
    */

    protected function privateHeaders(
        string $mimeType
    ): array {
        return [
            'Content-Type' => $mimeType,

            'Cache-Control' =>
            'private, no-store, max-age=0',

            'X-Content-Type-Options' => 'nosniff',

            'Referrer-Policy' => 'no-referrer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Nombre seguro de descarga
    |--------------------------------------------------------------------------
    */

    protected function downloadName(
        Recording $recording
    ): string {

        $extension = match (strtolower($recording->container ?? '')) {

            'mp4', 'fmp4' => 'mp4',

            'mpegts', 'ts' => 'ts',

            'webm' => 'webm',

            'mkv', 'matroska' => 'mkv',

            default => 'bin',
        };

        return sprintf(
            'atalaya-%s-%s.%s',

            $recording->camera_id,

            $recording->started_at?->format('Ymd-His')
                ?? $recording->id,

            $extension
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Permiso de descarga
    |--------------------------------------------------------------------------
    */

    protected function canDownload(
        Recording $recording
    ): bool {

        $user = $this->actor();

        if ($user->isSuperAdmin()) {
            return true;
        }

        $site = $recording->camera?->device?->site;

        return $site !== null
            && ! $site->trashed()
            && $site->is_active
            && $user->hasRole('customer')
            && $site->isOwnedBy($user);
    }

    /*
    |--------------------------------------------------------------------------
    | Entregar archivo local o remoto
    |--------------------------------------------------------------------------
    */

    protected function deliverFile(
        StorageLocation $location,
        string $path,
        string $mimeType,
        ?string $downloadName = null
    ): Response {

        $path = $this->normalizePath($path);

        try {

            $disk = $this->resolveDisk($location);
        } catch (Throwable $exception) {

            report($exception);

            abort(503, 'Almacenamiento no disponible.');
        }

        $headers = $this->privateHeaders($mimeType);

        /*
        |--------------------------------------------------------------------------
        | Almacenamiento local
        |--------------------------------------------------------------------------
        */

        if ($location->isLocal()) {

            $file = $this->resolveLocalFile(
                $disk,
                $path
            );

            if ($downloadName !== null) {

                return response()->download(
                    $file,
                    $downloadName,
                    $headers
                );
            }

            return response()->file(
                $file,
                $headers
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Almacenamiento S3 / R2
        |--------------------------------------------------------------------------
        */

        try {

            abort_unless(
                $disk->exists($path),
                404,
                'Archivo no encontrado.'
            );

            $options = [
                'ResponseContentType' => $mimeType,

                'ResponseCacheControl' =>
                'private, no-store, max-age=0',

                'ResponseContentDisposition' =>
                $downloadName !== null
                    ? 'attachment; filename="' . $downloadName . '"'
                    : 'inline',
            ];

            $url = $disk->temporaryUrl(
                $path,
                now()->addMinutes(15),
                $options
            );
        } catch (
            \Symfony\Component\HttpKernel\Exception\HttpException $exception
        ) {

            throw $exception;
        } catch (Throwable $exception) {

            report($exception);

            abort(503, 'No se pudo acceder al archivo.');
        }

        return redirect()->away(
            $url,
            302,
            [
                'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reproducir grabación
    |--------------------------------------------------------------------------
    */

    public function video(
        Request $request,
        string $recording
    ): Response {

        $recording = $this->resolveRecording(
            $recording
        );

        abort_unless(
            $recording->storageLocation
                && filled($recording->file_path),
            404
        );

        return $this->deliverFile(
            $recording->storageLocation,
            $recording->file_path,
            $this->videoMimeType($recording)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Miniatura de grabación
    |--------------------------------------------------------------------------
    */

    public function thumbnail(
        Request $request,
        string $recording
    ): Response {

        $recording = $this->resolveRecording(
            $recording
        );

        abort_unless(
            filled($recording->thumbnail_path),
            404
        );

        $path = $this->normalizePath(
            $recording->thumbnail_path
        );

        $mimeType = $this->imageMimeType($path);

        /*
    |--------------------------------------------------------------------------
    | Buscar miniatura en almacenamiento local
    |--------------------------------------------------------------------------
    */

        $localDisk = Storage::disk('local');

        if ($localDisk->exists($path)) {

            return response()->file(
                $this->resolveLocalFile(
                    $localDisk,
                    $path
                ),
                $this->privateHeaders($mimeType)
            );
        }

        /*
    |--------------------------------------------------------------------------
    | Buscar miniatura en almacenamiento remoto
    |--------------------------------------------------------------------------
    */

        abort_unless(
            $recording->storageLocation,
            404
        );

        return $this->deliverFile(
            $recording->storageLocation,
            $path,
            $mimeType
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Descargar grabación
    |--------------------------------------------------------------------------
    */

    public function download(
        Request $request,
        string $recording
    ): Response {

        $recording = $this->resolveRecording(
            $recording
        );

        abort_unless(
            $this->canDownload($recording),
            403
        );

        abort_unless(
            $recording->storageLocation
                && filled($recording->file_path),
            404
        );

        return $this->deliverFile(
            $recording->storageLocation,
            $recording->file_path,
            $this->videoMimeType($recording),
            $this->downloadName($recording)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Captura de evento
    |--------------------------------------------------------------------------
    */

    public function snapshot(
        Request $request,
        string $event
    ): Response {

        $event = $this->resolveEvent($event);

        abort_unless(
            filled($event->snapshot_path),
            404,
            'El evento no tiene una captura.'
        );

        $path = $this->normalizePath(
            $event->snapshot_path
        );

        $disk = Storage::disk('local');

        $file = $this->resolveLocalFile(
            $disk,
            $path
        );

        return response()->file(
            $file,
            $this->privateHeaders(
                $this->imageMimeType($path)
            )
        );
    }
}
