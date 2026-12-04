<?php

namespace App\Services\Cameras;

use App\Models\Device;
use App\Services\AutoRegister\DahuaAutoRegisterService;
use App\Services\MediaMTX\MediaMTXService;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DeviceSyncService
{
    public function __construct(
        private CameraService $cameraService,
        private CameraStreamService $streamService,
        private MediaMTXService $mediaMTX,
        private DahuaAutoRegisterService $autoRegisterService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Validar cambio a Registro activo
    |--------------------------------------------------------------------------
    */

    public function validateAutoRegisterMigration(Device $device): void
    {
        if (! $device->isDahua()) {
            throw ValidationException::withMessages([
                'connectionType' =>
                'Registro activo solamente está disponible para Dahua.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar conexión P2P anterior
        |--------------------------------------------------------------------------
        */

        if (
            $device->p2p_container_name ||
            $device->p2p_local_port ||
            $device->p2p_desired_connected ||
            $device->isP2pConnecting() ||
            $device->isP2pConnected()
        ) {
            throw ValidationException::withMessages([
                'connectionType' =>
                'Primero debe detenerse y liberarse la conexión P2P.',
            ]);
        }

        $cameras = $device->cameras()
            ->with('streams')
            ->get();

        try {

            foreach ($cameras as $camera) {

                if ($camera->isRecording()) {
                    throw ValidationException::withMessages([
                        'connectionType' =>
                        'La cámara ' . $camera->name
                            . ' tiene una grabación activa.',
                    ]);
                }

                foreach ($camera->streams as $stream) {

                    if (
                        $camera->is_active &&
                        $stream->is_active &&
                        ! in_array(
                            $stream->type,
                            ['main', 'sub'],
                            true
                        )
                    ) {
                        throw ValidationException::withMessages([
                            'connectionType' =>
                            'La cámara ' . $camera->name
                                . ' tiene un tipo de stream no compatible '
                                . 'con Registro activo.',
                        ]);
                    }

                    if (blank($stream->mediamtx_path)) {
                        continue;
                    }

                    $configuration = $this->mediaMTX
                        ->getPathConfig(
                            $stream->mediamtx_path
                        );

                    if ($configuration['record'] ?? false) {
                        throw ValidationException::withMessages([
                            'connectionType' =>
                            'La cámara ' . $camera->name
                                . ' tiene una grabación habilitada en MediaMTX.',
                        ]);
                    }
                }
            }
        } catch (ValidationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            throw ValidationException::withMessages([
                'connectionType' =>
                'No se pudo verificar el estado de las cámaras '
                    . 'en MediaMTX. No se realizó el cambio de conexión.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Sincronizar dispositivo
    |--------------------------------------------------------------------------
    */

    public function sync(Device $device): void
    {
        $device->refresh();

        /*
        |--------------------------------------------------------------------------
        | Dispositivo desactivado
        |--------------------------------------------------------------------------
        */

        if (! $device->is_active) {

            $this->unregisterStreams($device);

            if ($device->usesAutoRegister()) {

                if (! $this->autoRegisterService
                    ->unregisterDevice($device)) {

                    throw new RuntimeException(
                        'No se pudo desregistrar el dispositivo del SDK.'
                    );
                }

                $device->update([
                    'status' => Device::STATUS_OFFLINE,
                    'last_checked_at' => now(),
                    'last_error' => null,
                ]);
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Registro activo Dahua
        |--------------------------------------------------------------------------
        */

        if ($device->usesAutoRegister()) {

            $this->syncAutoRegister($device);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar conexión Dahua P2P
        |--------------------------------------------------------------------------
        */

        if ($device->usesDahuaP2p()) {

            if (! config('p2p.enabled')) {
                return;
            }

            if (! $device->isP2pConnected()) {
                return;
            }

            if (! $device->p2p_local_port) {
                throw new RuntimeException(
                    'El dispositivo P2P no tiene un puerto asignado.'
                );
            }

            if (! $device->p2p_container_name) {
                throw new RuntimeException(
                    'El dispositivo P2P no tiene un contenedor asignado.'
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar Hik-Connect
        |--------------------------------------------------------------------------
        */

        if ($device->usesHikConnect()) {

            if (! $device->isHikConnectConfigured()) {
                throw new RuntimeException(
                    'La configuración de Hik-Connect está incompleta.'
                );
            }

            // Hik-Connect importa únicamente los canales seleccionados.
            // No generar automáticamente los canales restantes.

            $this->syncStreams($device);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Generar cámaras faltantes
        |--------------------------------------------------------------------------
        */

        /*
|--------------------------------------------------------------------------
| Validar EZVIZ
|--------------------------------------------------------------------------
*/

        if ($device->usesEzviz()) {

            if (! $device->isEzvizConfigured()) {
                throw new RuntimeException(
                    'La configuración de EZVIZ está incompleta.'
                );
            }

            // EZVIZ importa las cámaras desde la cuenta cloud.
            // No generar automáticamente canales adicionales.

            $this->syncStreams($device);

            return;
        }

        /*
|--------------------------------------------------------------------------
| Generar cámaras faltantes
|--------------------------------------------------------------------------
*/

        $this->generateMissingCameras($device);

        /*
        |--------------------------------------------------------------------------
        | Sincronizar streams
        |--------------------------------------------------------------------------
        */

        $this->syncStreams($device);
    }

    /*
    |--------------------------------------------------------------------------
    | Sincronizar Registro activo Dahua
    |--------------------------------------------------------------------------
    */

    protected function syncAutoRegister(Device $device): void
    {
        if (! $device->isAutoRegisterConfigured()) {

            throw new RuntimeException(
                'La configuración de Registro activo está incompleta.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Autorizar dispositivo en el servicio Python
        |--------------------------------------------------------------------------
        */

        try {

            $response = $this->autoRegisterService
                ->registerDevice($device);

            $this->updateAutoRegisterStatus(
                $device,
                $response
            );
        } catch (Throwable $exception) {

            $device->update([
                'status' => Device::STATUS_ERROR,
                'last_checked_at' => now(),
                'last_error' =>
                'No se pudo autorizar el dispositivo en Dahua SDK.',
            ]);

            throw new RuntimeException(
                'No se pudo registrar el dispositivo en Dahua SDK.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Generar cámaras y configurar MediaMTX
        |--------------------------------------------------------------------------
        */

        $this->generateMissingCameras($device);

        $this->syncStreams($device);
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar estado de Registro activo
    |--------------------------------------------------------------------------
    */

    protected function updateAutoRegisterStatus(
        Device $device,
        array $response
    ): void {

        $status = match ($response['status'] ?? null) {

            'online' => Device::STATUS_ONLINE,

            'offline' => Device::STATUS_OFFLINE,

            'error' => Device::STATUS_ERROR,

            default => Device::STATUS_UNKNOWN,
        };

        $data = [
            'status' => $status,
            'last_checked_at' => now(),
            'last_error' => $response['last_error'] ?? null,
        ];

        if ($status === Device::STATUS_ONLINE) {

            $data['last_seen_at'] = now();

            $data['last_error'] = null;
        }

        $device->update($data);
    }

    /*
    |--------------------------------------------------------------------------
    | Consultar estado actual de Registro activo
    |--------------------------------------------------------------------------
    */

    public function refreshAutoRegisterStatus(
        Device $device
    ): array {

        $device->refresh();

        if (
            ! $device->is_active ||
            ! $device->isAutoRegisterConfigured()
        ) {

            throw new RuntimeException(
                'El dispositivo no tiene Registro activo habilitado.'
            );
        }

        try {

            $response = $this->autoRegisterService
                ->deviceStatus($device);

            $this->updateAutoRegisterStatus(
                $device,
                $response
            );

            return $response;
        } catch (Throwable $exception) {

            $device->update([
                'status' => Device::STATUS_UNKNOWN,
                'last_checked_at' => now(),
                'last_error' =>
                'No se pudo consultar el estado de Dahua SDK.',
            ]);

            throw new RuntimeException(
                'No se pudo consultar el estado del dispositivo.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Generar cámaras faltantes
    |--------------------------------------------------------------------------
    */

    protected function generateMissingCameras(
        Device $device
    ): void {

        $supportedBrands = [
            Device::BRAND_HIKVISION,
            Device::BRAND_EZVIZ,
            Device::BRAND_DAHUA,
        ];

        if (! in_array(
            strtolower($device->brand),
            $supportedBrands,
            true
        )) {
            return;
        }

        for (
            $channel = 1;
            $channel <= $device->channels_count;
            $channel++
        ) {

            $exists = $device->cameras()
                ->withTrashed()
                ->where('channel', $channel)
                ->exists();

            if ($exists) {
                continue;
            }

            $this->cameraService->create($device, [
                'name' => 'Cámara ' . $channel,
                'channel' => $channel,
                'is_active' => true,
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Sincronizar streams
    |--------------------------------------------------------------------------
    */

    protected function syncStreams(
        Device $device
    ): void {

        $cameras = $device->cameras()
            ->with('streams')
            ->get();

        $errors = [];

        foreach ($cameras as $camera) {

            foreach ($camera->streams as $stream) {

                if (
                    ! $camera->is_active ||
                    ! $stream->is_active
                ) {

                    $success = $this->streamService
                        ->unregister($stream);
                } else {

                    $success = $this->streamService
                        ->register($stream);
                }

                if (! $success) {

                    $errors[] = $camera->name
                        . ' (' . $stream->type . ')';
                }
            }
        }

        if (! empty($errors)) {

            throw new RuntimeException(
                'No se pudieron sincronizar los streams: '
                    . implode(', ', $errors)
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Desregistrar streams
    |--------------------------------------------------------------------------
    */

    public function unregisterStreams(
        Device $device
    ): void {

        $cameras = $device->cameras()
            ->with('streams')
            ->get();

        $errors = [];

        foreach ($cameras as $camera) {

            foreach ($camera->streams as $stream) {

                $success = $this->streamService
                    ->unregister($stream);

                if (! $success) {

                    $errors[] = $camera->name
                        . ' (' . $stream->type . ')';
                }
            }
        }

        if (! empty($errors)) {

            throw new RuntimeException(
                'No se pudieron desregistrar los streams: '
                    . implode(', ', $errors)
            );
        }
    }
}
