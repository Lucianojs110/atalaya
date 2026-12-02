<?php

namespace App\Services\Cameras;

use App\Models\Device;
use App\Services\P2p\P2pManager;
use App\Services\MediaMTX\MediaMTXService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DeviceDeletionService
{
    public function __construct(
        protected DeviceSyncService $syncService,
        protected P2pManager $p2pManager,
        protected MediaMTXService $mediaMTX
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Validar eliminación
    |--------------------------------------------------------------------------
    */

    public function validateDeletion(Device $device): void
    {
        $cameras = $device->cameras()
            ->with('streams')
            ->get();

        foreach ($cameras as $camera) {

            if ($camera->isRecording()) {
                throw new RuntimeException(
                    'La cámara ' . $camera->name
                        . ' tiene una grabación activa.'
                );
            }

            foreach ($camera->streams as $stream) {

                if (blank($stream->mediamtx_path)) {
                    continue;
                }

                $configuration = $this->mediaMTX
                    ->getPathConfig($stream->mediamtx_path);

                if ($configuration['record'] ?? false) {
                    throw new RuntimeException(
                        'La cámara ' . $camera->name
                            . ' tiene una grabación habilitada.'
                    );
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar dispositivo
    |--------------------------------------------------------------------------
    */

    public function delete(Device $device): void
    {
        $device->refresh();

        $this->validateDeletion($device);

        /*
        |--------------------------------------------------------------------------
        | Desactivar dispositivo y reconexión automática
        |--------------------------------------------------------------------------
        */

        $device->forceFill([
            'is_active' => false,
            'p2p_desired_connected' => false,
        ])->save();

        /*
        |--------------------------------------------------------------------------
        | Detener streams y desregistrar conexiones
        |--------------------------------------------------------------------------
        */

        $this->syncService->sync($device);

        /*
        |--------------------------------------------------------------------------
        | Liberar recursos Dahua P2P
        |--------------------------------------------------------------------------
        */

        if ($device->usesDahuaP2p()) {

            $this->p2pManager->release($device);
        }

        /*
        |--------------------------------------------------------------------------
        | Eliminación lógica
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use ($device) {

            $cameras = $device->cameras()
                ->with('streams')
                ->get();

            foreach ($cameras as $camera) {

                foreach ($camera->streams as $stream) {

                    $stream->update([
                        'is_active' => false,
                        'status' => 'unknown',
                        'last_error' => null,
                    ]);

                    $stream->delete();
                }

                $camera->update([
                    'is_active' => false,
                    'status' => 'offline',
                    'last_error' => null,
                ]);

                $camera->delete();
            }

            $device->update([
                'is_active' => false,
                'status' => Device::STATUS_OFFLINE,
                'p2p_desired_connected' => false,
                'last_error' => null,
                'last_checked_at' => now(),
            ]);

            $device->delete();
        });
    }
}
