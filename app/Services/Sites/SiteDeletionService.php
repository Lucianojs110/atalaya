<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Services\Cameras\DeviceDeletionService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SiteDeletionService
{
    public function __construct(
        protected DeviceDeletionService $deviceDeletionService
    ) {}

    public function delete(Site $site): void
    {
        $site->refresh();

        $devices = $site->devices()->get();

        /*
        |--------------------------------------------------------------------------
        | Validar todos los dispositivos
        |--------------------------------------------------------------------------
        */

        foreach ($devices as $device) {
            $this->deviceDeletionService
                ->validateDeletion($device);
        }

        /*
        |--------------------------------------------------------------------------
        | Desactivar instalación
        |--------------------------------------------------------------------------
        */

        $site->update([
            'is_active' => false,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Eliminar dispositivos
        |--------------------------------------------------------------------------
        */

        foreach ($devices as $device) {

            $this->deviceDeletionService
                ->delete($device);
        }

        /*
        |--------------------------------------------------------------------------
        | Eliminar instalación
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use ($site) {

            if ($site->devices()->exists()) {
                throw new RuntimeException(
                    'La instalación todavía tiene dispositivos asociados.'
                );
            }

            DB::table('site_user')
                ->where('site_id', $site->id)
                ->update([
                    'is_active' => false,
                    'updated_at' => now(),
                ]);

            $site->delete();
        });
    }
}
