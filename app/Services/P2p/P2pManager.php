<?php

namespace App\Services\P2p;

use App\Models\Device;
use App\Services\P2p\Contracts\P2pConnectorInterface;
use RuntimeException;

class P2pManager
{
    public function __construct(
        protected DahuaP2pService $dahua
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Obtener conector
    |--------------------------------------------------------------------------
    */

    public function driver(
        Device $device
    ): P2pConnectorInterface {

        if (! $device->usesP2p()) {
            throw new RuntimeException(
                'El dispositivo no utiliza una conexión P2P.'
            );
        }

        return match ($device->brand) {

            Device::BRAND_DAHUA => $this->dahua,

            default => throw new RuntimeException(
                'El fabricante no tiene soporte P2P.'
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Operaciones
    |--------------------------------------------------------------------------
    */

    public function supports(Device $device): bool
    {
        return $this->dahua->supports($device);
    }

    public function connect(Device $device): void
    {
        $this->driver($device)->connect($device);
    }

    public function disconnect(Device $device): void
    {
        $this->driver($device)->disconnect($device);
    }

    public function restart(Device $device): void
    {
        $this->driver($device)->restart($device);
    }

    public function isConnected(Device $device): bool
    {
        if (! $this->supports($device)) {
            return false;
        }

        return $this->driver($device)
            ->isConnected($device);
    }
    public function release(Device $device): void
    {
        $this->driver($device)->release($device);
    }

    public function getRtspUrl(
        Device $device,
        int $channel = 1,
        string $stream = 'main'
    ): string {

        return $this->driver($device)->getRtspUrl(
            $device,
            $channel,
            $stream
        );
    }
}
