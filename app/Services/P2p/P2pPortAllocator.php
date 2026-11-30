<?php

namespace App\Services\P2p;

use App\Models\Device;
use RuntimeException;

class P2pPortAllocator
{
    public function allocate(Device $device): int
    {
        if ($device->p2p_local_port) {
            return (int) $device->p2p_local_port;
        }

        $start = (int) config('p2p.ports.start', 18554);
        $end = (int) config('p2p.ports.end', 19554);

        $usedPorts = Device::query()
            ->whereNotNull('p2p_local_port')
            ->pluck('p2p_local_port')
            ->map(fn($port) => (int) $port)
            ->all();

        for ($port = $start; $port <= $end; $port++) {
            if (in_array($port, $usedPorts, true)) {
                continue;
            }

            if (!$this->isAvailable($port)) {
                continue;
            }

            return $port;
        }

        throw new RuntimeException(
            'No hay puertos disponibles para conexiones P2P.'
        );
    }

    public function isAvailable(int $port): bool
    {
        $address = config(
            'p2p.docker.bind_address',
            '127.0.0.1'
        );

        $socket = @stream_socket_server(
            "tcp://{$address}:{$port}",
            $errno,
            $error
        );

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }
}
