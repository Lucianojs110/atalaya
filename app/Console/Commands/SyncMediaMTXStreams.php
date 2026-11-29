<?php

namespace App\Console\Commands;

use App\Models\CameraStream;
use App\Services\Cameras\CameraStreamService;
use App\Services\MediaMTX\MediaMTXService;
use Illuminate\Console\Command;
use Throwable;

class SyncMediaMTXStreams extends Command
{
    protected $signature = 'atalaya:sync-streams';

    protected $description =
    'Recupera los streams faltantes en MediaMTX';

    public function handle(
        MediaMTXService $mediaMTX,
        CameraStreamService $streamService
    ): int {

        if (! $mediaMTX->isAvailable()) {

            $this->warn('MediaMTX no está disponible.');

            return self::FAILURE;
        }

        $restored = 0;
        $existing = 0;
        $failed = 0;

        try {

            $streams = CameraStream::query()
                ->active()
                ->whereNotNull('mediamtx_path')
                ->whereHas('camera', function ($query) {

                    $query->where('is_active', true)
                        ->whereHas('device', function ($query) {

                            $query->where('is_active', true)
                                ->whereHas('site', function ($query) {

                                    $query->where('is_active', true);
                                });
                        });
                })
                ->with('camera.device')
                ->get();

            foreach ($streams as $stream) {

                $configuration = $mediaMTX->getPathConfig(
                    $stream->mediamtx_path
                );

                if ($configuration !== null) {

                    $existing++;

                    continue;
                }

                if ($streamService->register($stream)) {

                    $restored++;

                    $this->info(
                        'Stream recuperado: '
                            . $stream->mediamtx_path
                    );
                } else {

                    $failed++;

                    $this->error(
                        'No se pudo recuperar: '
                            . $stream->mediamtx_path
                    );
                }
            }
        } catch (Throwable $exception) {

            $this->error(
                'Error durante la sincronización con MediaMTX.'
            );

            return self::FAILURE;
        }

        $this->info("Existentes: {$existing}");
        $this->info("Recuperados: {$restored}");
        $this->info("Fallidos: {$failed}");

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
