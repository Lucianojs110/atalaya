<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\DeviceEventNotification;
use App\Services\MediaMTX\MediaMTXService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CameraActivationService
{
    public function __construct(
        protected CameraStreamService $streamService,
        protected MediaMTXService $mediaMTX
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Activar cámara
    |--------------------------------------------------------------------------
    */

    public function activate(Camera $camera): array
    {
        return Cache::lock(
            'camera-activation:' . $camera->id,
            300
        )->block(10, function () use ($camera) {

            $camera->refresh();

            $this->validateActivation($camera);

            $camera->update([
                'is_active' => true,
                'status' => Camera::STATUS_UNKNOWN,
                'last_error' => null,
            ]);

            $results = [];
            $errors = [];

            foreach ($camera->streams()->active()->get() as $stream) {

                try {

                    $registered = $this->streamService
                        ->register($stream);

                    $results[$stream->id] = $registered;

                    if (! $registered) {
                        $errors[] = "No se pudo registrar el stream {$stream->id}.";
                    }
                } catch (Throwable $exception) {

                    $results[$stream->id] = false;

                    $errors[] = "Error al registrar el stream {$stream->id}.";

                    Log::warning('Error al activar stream', [
                        'camera_id' => $camera->id,
                        'stream_id' => $stream->id,
                    ]);
                }
            }

            if (! empty($errors)) {

                $camera->markError(
                    implode(' ', $errors)
                );
            }

            return [
                'success' => empty($errors),
                'camera_id' => $camera->id,
                'is_active' => true,
                'streams' => $results,
                'errors' => $errors,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar cámara
    |--------------------------------------------------------------------------
    */

    public function deactivate(Camera $camera): array
    {
        return Cache::lock(
            'camera-activation:' . $camera->id,
            300
        )->block(10, function () use ($camera) {

            $camera->refresh();

            if ($camera->trashed()) {
                throw new RuntimeException(
                    'La cámara está eliminada.'
                );
            }

            // No interrumpir trabajos de grabación
            // sin un proceso de finalización definido.

            if ($camera->isRecording()) {
                throw new RuntimeException(
                    'La cámara tiene una grabación activa.'
                );
            }

            $streams = $camera->streams()->get();

            // Verificar grabaciones directamente en MediaMTX.

            foreach ($streams as $stream) {

                if (blank($stream->mediamtx_path)) {
                    continue;
                }

                $configuration = $this->mediaMTX
                    ->getPathConfig($stream->mediamtx_path);

                if ($configuration['record'] ?? false) {
                    throw new RuntimeException(
                        'La cámara está grabando en MediaMTX.'
                    );
                }
            }

            // Desactivar primero en la base de datos
            // para evitar nuevas transmisiones y alertas.

            $cancelledNotifications = DB::transaction(
                function () use ($camera) {

                    $camera->update([
                        'is_active' => false,
                        'status' => Camera::STATUS_UNKNOWN,
                        'last_error' => null,
                    ]);

                    return $this->cancelPendingNotifications(
                        $camera
                    );
                }
            );

            $results = [];
            $errors = [];

            // Detener únicamente los streams de esta cámara.

            foreach ($streams as $stream) {

                try {

                    $stopped = $this->streamService
                        ->unregister($stream);

                    $results[$stream->id] = $stopped;

                    if (! $stopped) {
                        $errors[] = "No se pudo detener el stream {$stream->id}.";
                    }
                } catch (Throwable $exception) {

                    $results[$stream->id] = false;

                    $errors[] = "Error al detener el stream {$stream->id}.";

                    Log::warning('Error al desactivar stream', [
                        'camera_id' => $camera->id,
                        'stream_id' => $stream->id,
                    ]);
                }
            }

            if (! empty($errors)) {

                $camera->markError(
                    implode(' ', $errors)
                );
            }

            return [
                'success' => empty($errors),
                'camera_id' => $camera->id,
                'is_active' => false,
                'streams' => $results,
                'cancelled_notifications' =>
                $cancelledNotifications,
                'errors' => $errors,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Establecer estado
    |--------------------------------------------------------------------------
    */

    public function setActive(
        Camera $camera,
        bool $active
    ): array {
        return $active
            ? $this->activate($camera)
            : $this->deactivate($camera);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar activación
    |--------------------------------------------------------------------------
    */

    protected function validateActivation(
        Camera $camera
    ): void {
        if ($camera->trashed()) {
            throw new RuntimeException(
                'La cámara está eliminada.'
            );
        }

        $device = $camera->device()->first();

        if (! $device || $device->trashed()) {
            throw new RuntimeException(
                'El dispositivo no está disponible.'
            );
        }

        if (! $device->is_active) {
            throw new RuntimeException(
                'El dispositivo está desactivado.'
            );
        }

        $site = $device->site()->first();

        if (! $site || $site->trashed()) {
            throw new RuntimeException(
                'La instalación no está disponible.'
            );
        }

        if (! $site->is_active) {
            throw new RuntimeException(
                'La instalación está desactivada.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar notificaciones pendientes
    |--------------------------------------------------------------------------
    */

    protected function cancelPendingNotifications(
        Camera $camera
    ): int {
        return DeviceEventNotification::query()
            ->whereHas('event', function ($query) use ($camera) {

                $query->where('camera_id', $camera->id);
            })
            ->whereIn('status', [
                DeviceEventNotification::STATUS_PENDING,
                DeviceEventNotification::STATUS_FAILED,
            ])
            ->update([
                'status' =>
                DeviceEventNotification::STATUS_CANCELLED,

                'next_attempt_at' => null,

                'last_error' =>
                'La cámara fue desactivada.',

                'updated_at' => now(),
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Estado operativo
    |--------------------------------------------------------------------------
    */

    public function isOperational(Camera $camera): bool
    {
        $camera->refresh();

        if ($camera->trashed() || ! $camera->is_active) {
            return false;
        }

        $device = $camera->device()->first();

        if (
            ! $device
            || $device->trashed()
            || ! $device->is_active
        ) {
            return false;
        }

        $site = $device->site()->first();

        return $site !== null
            && ! $site->trashed()
            && $site->is_active;
    }
}
