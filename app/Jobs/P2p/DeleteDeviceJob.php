<?php

namespace App\Jobs\P2p;

use App\Models\Device;
use App\Services\Cameras\DeviceDeletionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeleteDeviceJob implements ShouldQueue, ShouldBeUnique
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
        $this->onConnection('database');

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
        DeviceDeletionService $deletionService
    ): void {
        $device = Device::find($this->deviceId);

        if (! $device) {
            return;
        }

        $deletionService->delete($device);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Error eliminando dispositivo.', [
            'device_id' => $this->deviceId,
            'error' => $exception->getMessage(),
        ]);

        Device::whereKey($this->deviceId)->update([
            'last_error' => 'No se pudo completar la eliminación del dispositivo.',
            'last_checked_at' => now(),
        ]);
    }
}
