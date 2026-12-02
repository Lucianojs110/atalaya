<?php

namespace App\Jobs\P2p;

use App\Models\Site;
use App\Services\Sites\SiteDeletionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeleteSiteJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 300;

    public int $uniqueFor = 1800;

    public function __construct(
        public int $siteId
    ) {
        $this->onConnection('database');

        $this->onQueue(config('p2p.queue', 'p2p'));
    }

    public function uniqueId(): string
    {
        return (string) $this->siteId;
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(
        SiteDeletionService $deletionService
    ): void {
        $site = Site::find($this->siteId);

        if (! $site) {
            return;
        }

        $deletionService->delete($site);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Error eliminando instalación.', [
            'site_id' => $this->siteId,
            'error' => $exception->getMessage(),
        ]);
    }
}
