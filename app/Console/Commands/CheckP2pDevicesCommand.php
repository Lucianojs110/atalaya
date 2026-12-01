<?php

namespace App\Console\Commands;

use App\Jobs\P2p\CheckP2pDeviceJob;
use App\Jobs\P2p\ConnectP2pDeviceJob;
use App\Models\Device;
use Illuminate\Console\Command;

class CheckP2pDevicesCommand extends Command
{
    protected $signature = 'p2p:check';

    protected $description =
    'Comprueba y recupera las conexiones P2P';

    public function handle(): int
    {
        if (! config('p2p.enabled')) {
            $this->info(
                'El servicio P2P está deshabilitado.'
            );

            return self::SUCCESS;
        }

        $checked = 0;
        $reconnecting = 0;

        /*
        |--------------------------------------------------------------------------
        | Comprobar conexiones activas
        |--------------------------------------------------------------------------
        */

        Device::query()
            ->active()
            ->p2p()
            ->where(
                'p2p_status',
                Device::P2P_CONNECTED
            )
            ->select('id')
            ->chunkById(100, function ($devices) use (&$checked) {

                foreach ($devices as $device) {
                    CheckP2pDeviceJob::dispatch(
                        $device->id
                    );

                    $checked++;
                }
            });

        /*
        |--------------------------------------------------------------------------
        | Reconexión automática
        |--------------------------------------------------------------------------
        */

        if (config('p2p.reconnect.enabled')) {

            $retryInterval = max(
                60,
                (int) config(
                    'p2p.reconnect.retry_interval',
                    120
                )
            );

            $retryBefore = now()->subSeconds(
                $retryInterval
            );

            Device::query()
                ->active()
                ->p2p()
                ->where('p2p_desired_connected', true)
                ->where(function ($query) use ($retryBefore) {

                    $query->where(function ($query) use ($retryBefore) {

                        $query->whereIn('p2p_status', [
                            Device::P2P_DISCONNECTED,
                            Device::P2P_ERROR,
                        ])
                            ->where(function ($query) use ($retryBefore) {

                                $query->whereNull('p2p_last_checked_at')
                                    ->orWhere(
                                        'p2p_last_checked_at',
                                        '<=',
                                        $retryBefore
                                    );
                            });
                    })
                        ->orWhere(function ($query) {

                            // Recuperar conexiones que quedaron
                            // en proceso por una interrupción.

                            $query->where(
                                'p2p_status',
                                Device::P2P_CONNECTING
                            )
                                ->where(function ($query) {

                                    $query->whereNull('p2p_last_checked_at')
                                        ->orWhere(
                                            'p2p_last_checked_at',
                                            '<=',
                                            now()->subMinutes(10)
                                        );
                                });
                        });
                })
                ->chunkById(
                    100,
                    function ($devices) use (&$reconnecting) {

                        foreach ($devices as $device) {

                            if (! $device->shouldMaintainP2pConnection()) {
                                continue;
                            }

                            ConnectP2pDeviceJob::dispatch(
                                $device->id
                            );

                            $reconnecting++;
                        }
                    }
                );
        }

        $this->info(
            "Comprobaciones solicitadas: {$checked}"
        );

        $this->info(
            "Solicitudes de reconexión: {$reconnecting}"
        );

        return self::SUCCESS;
    }
}
