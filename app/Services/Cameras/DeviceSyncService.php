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

            foreach ($device->cameras as $camera) {

                foreach ($camera->streams as $stream) {

                    if (! $this->streamService->unregister($stream)) {
                        throw new RuntimeException(
                            'No se pudo desactivar un stream.'
                        );
                    }
                }
            }

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Generar cámaras faltantes
        |--------------------------------------------------------------------------
        */

        $supportedBrands = [
            'hikvision',
            'ezviz',
            'dahua',
        ];

        if (in_array(
            strtolower($device->brand),
            $supportedBrands,
            true
        )) {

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

        $cameras = $device->cameras()
            ->with('streams')
            ->get();

        $errors = [];

        foreach ($cameras as $camera) {

            foreach ($camera->streams as $stream) {

                if (! $camera->is_active || ! $stream->is_active) {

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
}
