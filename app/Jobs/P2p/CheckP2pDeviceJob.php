<?php

namespace App\Jobs\P2p;

use App\Models\Device;
use App\Services\P2p\P2pManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class CheckP2pDeviceJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 300;

    public function __construct(
        public int $deviceId
    ) {
        $this->onQueue(config('p2p.queue', 'p2p'));
    }

    public function uniqueId(): string
    {
        return (string) $this->deviceId;
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                "p2p-operation:{$this->deviceId}"
            ))
                ->shared()
                ->dontRelease()
                ->expireAfter(350),
        ];
    }

    public function handle(P2pManager $manager): void
    {
        if (! config('p2p.enabled')) {
            return;
        }

        $device = Device::find($this->deviceId);

        if (! $device || ! $device->is_active) {
            return;
        }

        if (! $manager->supports($device)) {
            return;
        }

        if (! $device->isP2pConnected()) {
            return;
        }

        $cacheKey = "p2p:health-failures:{$device->id}";

        $maxFailures = max(
            1,
            (int) config('p2p.connection.health_max_failures', 3)
        );

        $connected = $manager->isConnected($device);

        $query = Device::query()
            ->whereKey($device->id)
            ->where('p2p_status', Device::P2P_CONNECTED);

        /*
        |--------------------------------------------------------------------------
        | Conexión saludable
        |--------------------------------------------------------------------------
        */

        if ($connected) {

            Cache::forget($cacheKey);

            $query->update([
                'p2p_last_checked_at' => now(),
                'p2p_last_error' => null,
            ]);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Registrar fallo consecutivo
        |--------------------------------------------------------------------------
        */

        $failures = (int) Cache::get($cacheKey, 0) + 1;

        Cache::put(
            $cacheKey,
            $failures,
            now()->addMinutes(10)
        );

        /*
        |--------------------------------------------------------------------------
        | Fallo temporal
        |--------------------------------------------------------------------------
        */

        if ($failures < $maxFailures) {

            $query->update([
                'p2p_last_checked_at' => now(),
                'p2p_last_error' =>
                "Comprobación P2P fallida ({$failures}/{$maxFailures}).",
            ]);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Conexión perdida
        |--------------------------------------------------------------------------
        */

        $query->update([
            'p2p_status' => Device::P2P_ERROR,
            'p2p_connected_at' => null,
            'p2p_last_checked_at' => now(),
            'p2p_last_error' =>
            'El DVR no responde a las comprobaciones RTSP.',
        ]);

        Cache::forget($cacheKey);
    }
}
