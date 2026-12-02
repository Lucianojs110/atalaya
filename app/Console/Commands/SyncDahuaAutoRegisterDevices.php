<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\AutoRegister\DahuaAutoRegisterService;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncDahuaAutoRegisterDevices extends Command
{
    protected $signature = 'atalaya:sync-auto-register';

    protected $description =
    'Sincronizar dispositivos Dahua con Registro activo';

    public function handle(
        DahuaAutoRegisterService $service,
        DeviceSyncService $syncService
    ): int {

        /*
        |--------------------------------------------------------------------------
        | Consultar disponibilidad del SDK
        |--------------------------------------------------------------------------
        */

        try {

            $health = $service->health();

            if (($health['status'] ?? null) !== 'ok') {

                $this->markServiceUnavailable();

                $this->error('Dahua SDK no está disponible.');

                return self::FAILURE;
            }
        } catch (Throwable $exception) {

            $this->markServiceUnavailable();

            $this->error('No se pudo conectar con Dahua SDK.');

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Consultar dispositivos autorizados
        |--------------------------------------------------------------------------
        */

        try {

            $registeredDevices = collect(
                $service->listDevices()
            )->keyBy('device_id');
        } catch (Throwable $exception) {

            $this->error(
                'No se pudieron consultar los dispositivos del SDK.'
            );

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Sincronizar dispositivos activos
        |--------------------------------------------------------------------------
        */

        $processed = 0;
        $errors = 0;

        Device::query()
            ->where('brand', Device::BRAND_DAHUA)
            ->where(
                'connection_type',
                Device::CONNECTION_AUTO_REGISTER
            )
            ->where('is_active', true)
            ->chunkById(50, function ($devices) use (
                $service,
                $syncService,
                $registeredDevices,
                &$processed,
                &$errors
            ) {

                foreach ($devices as $device) {

                    try {

                        if (! $device->isAutoRegisterConfigured()) {

                            $device->update([
                                'status' => Device::STATUS_ERROR,
                                'last_checked_at' => now(),
                                'last_error' =>
                                'Configuración de Registro activo incompleta.',
                            ]);

                            $errors++;

                            continue;
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Recuperar autorización después de reinicios
                        |--------------------------------------------------------------------------
                        */

                        if (! $registeredDevices->has($device->id)) {

                            $service->registerDevice($device);

                            $this->info(
                                "Dispositivo {$device->id} autorizado."
                            );
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | Actualizar estado
                        |--------------------------------------------------------------------------
                        */

                        $syncService
                            ->refreshAutoRegisterStatus($device);

                        $processed++;
                    } catch (Throwable $exception) {

                        $errors++;

                        $device->update([
                            'status' => Device::STATUS_UNKNOWN,
                            'last_checked_at' => now(),
                            'last_error' =>
                            'Error de sincronización con Dahua SDK.',
                        ]);

                        $this->warn(
                            "Error sincronizando dispositivo {$device->id}."
                        );
                    }
                }
            });

        /*
        |--------------------------------------------------------------------------
        | Desregistrar dispositivos eliminados o desactivados
        |--------------------------------------------------------------------------
        */

        foreach ($registeredDevices as $deviceId => $remoteDevice) {

            $device = Device::withTrashed()->find($deviceId);

            if (
                $device &&
                ! $device->trashed() &&
                $device->is_active &&
                $device->usesDahuaAutoRegister()
            ) {
                continue;
            }

            try {

                if ($device && $device->usesDahuaAutoRegister()) {

                    $syncService->unregisterStreams($device);
                } else {

                    // Sin modelo local no podemos comprobar
                    // de forma segura sus grabaciones.

                    $this->warn(
                        "Dispositivo remoto {$deviceId} sin modelo local."
                    );

                    $errors++;

                    continue;
                }

                if (! $service->unregisterDevice($device)) {

                    throw new \RuntimeException(
                        'No se pudo desregistrar el dispositivo.'
                    );
                }

                $device->update([
                    'status' => Device::STATUS_OFFLINE,
                    'last_checked_at' => now(),
                    'last_error' => null,
                ]);

                $this->info(
                    "Dispositivo {$deviceId} desregistrado."
                );
            } catch (Throwable $exception) {

                $errors++;

                $this->warn(
                    "No se pudo desregistrar el dispositivo {$deviceId}."
                );
            }
        }

        $this->info(
            "Dispositivos sincronizados: {$processed}. Errores: {$errors}."
        );

        return $errors > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    /*
    |--------------------------------------------------------------------------
    | Marcar servicio no disponible
    |--------------------------------------------------------------------------
    */

    protected function markServiceUnavailable(): void
    {
        Device::query()
            ->where('brand', Device::BRAND_DAHUA)
            ->where(
                'connection_type',
                Device::CONNECTION_AUTO_REGISTER
            )
            ->where('is_active', true)
            ->update([
                'status' => Device::STATUS_UNKNOWN,
                'last_checked_at' => now(),
                'last_error' =>
                'El servicio Dahua SDK no está disponible.',
            ]);
    }
}
