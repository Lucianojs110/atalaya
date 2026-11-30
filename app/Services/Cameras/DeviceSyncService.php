<?php

namespace App\Services\Cameras;

use App\Models\Device;
use RuntimeException;

class DeviceSyncService
{
    public function __construct(
        private CameraService $cameraService,
        private CameraStreamService $streamService
    ) {}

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

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar conexión P2P
        |--------------------------------------------------------------------------
        */

        if ($device->usesP2p()) {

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
                    ! $camera->is_active
                    || ! $stream->is_active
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
