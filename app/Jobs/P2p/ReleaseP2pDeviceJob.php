<?php

namespace App\Jobs\P2p;

use App\Models\Device;
use App\Services\P2p\P2pManager;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class ReleaseP2pDeviceJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 240;

    public int $uniqueFor = 1800;

    public function __construct(
        public int $deviceId
    ) {
        $this->onQueue(config('p2p.queue', 'p2p'));
    }

    public function uniqueId(): string
    {
        return (string) $this->deviceId;
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                "p2p-operation:{$this->deviceId}"
            ))
                ->shared()
                ->releaseAfter(60)
                ->expireAfter(350),
        ];
    }

    public function handle(
        P2pManager $manager,
        DeviceSyncService $syncService
    ): void {

        $device = Device::find($this->deviceId);

        if (! $device) {
            return;
        }

        if (! $manager->supports($device)) {
            return;
        }

        /*
         * Retirar las fuentes de MediaMTX.
         */

        $syncService->unregisterStreams($device);

        /*
         * Eliminar el contenedor y liberar el puerto.
         */

        $manager->release($device);
    }
}
