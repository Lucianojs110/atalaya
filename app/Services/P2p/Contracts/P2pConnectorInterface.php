<?php

namespace App\Services\P2p\Contracts;

use App\Models\Device;

interface P2pConnectorInterface
{
    public function supports(Device $device): bool;

    public function connect(Device $device): void;

    public function disconnect(Device $device): void;

    public function restart(Device $device): void;

    public function release(Device $device): void;

    public function isConnected(Device $device): bool;

    public function getRtspUrl(
        Device $device,
        int $channel = 1,
        string $stream = 'main'
    ): string;
}
