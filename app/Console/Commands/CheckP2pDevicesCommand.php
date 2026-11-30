<?php

namespace App\Console\Commands;

use App\Jobs\P2p\CheckP2pDeviceJob;
use App\Models\Device;
use Illuminate\Console\Command;

class CheckP2pDevicesCommand extends Command
{
    protected $signature = 'p2p:check';

    protected $description = 'Comprueba las conexiones P2P activas';

    public function handle(): int
    {
        if (!config('p2p.enabled')) {

            $this->info('El servicio P2P está deshabilitado.');

            return self::SUCCESS;
        }

        $count = 0;

        Device::query()
            ->active()
            ->p2p()
            ->where('p2p_status', Device::P2P_CONNECTED)
            ->select('id')
            ->chunkById(100, function ($devices) use (&$count) {

                foreach ($devices as $device) {

                    CheckP2pDeviceJob::dispatch(
                        $device->id
                    );

                    $count++;
                }
            });

        $this->info(
            "Dispositivos P2P enviados a comprobación: {$count}"
        );

        return self::SUCCESS;
    }
}
