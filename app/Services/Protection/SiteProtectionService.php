<?php

namespace App\Services\Protection;

use App\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use DomainException;

class SiteProtectionService
{
    /*
    |--------------------------------------------------------------------------
    | Estados de protección
    |--------------------------------------------------------------------------
    */

    public const STATUS_PROTECTED = 'protected';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_SITE_DISABLED = 'site_disabled';

    /*
    |--------------------------------------------------------------------------
    | Estado de protección
    |--------------------------------------------------------------------------
    */

    public function getStatus(
        Site $site,
        ?CarbonInterface $date = null
    ): string {
        $date ??= now();

        if ($site->trashed() || ! $site->is_active) {
            return self::STATUS_SITE_DISABLED;
        }

        if (! $site->protection_enabled) {
            return self::STATUS_DISABLED;
        }

        if (
            $site->protection_paused_until
            && $site->protection_paused_until->gt($date)
        ) {
            return self::STATUS_PAUSED;
        }

        return self::STATUS_PROTECTED;
    }

    public function isProtected(
        Site $site,
        ?CarbonInterface $date = null
    ): bool {
        return $this->getStatus($site, $date)
            === self::STATUS_PROTECTED;
    }

    /*
    |--------------------------------------------------------------------------
    | Etiquetas
    |--------------------------------------------------------------------------
    */

    public function getStatusLabel(
        Site $site
    ): string {
        return match ($this->getStatus($site)) {

            self::STATUS_PROTECTED =>
            'Protección general habilitada',

            self::STATUS_DISABLED =>
            'Protección general desactivada',

            self::STATUS_PAUSED =>
            'Protección general pausada',

            self::STATUS_SITE_DISABLED =>
            'Instalación desactivada',

            default =>
            'Estado desconocido',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Activar protección
    |--------------------------------------------------------------------------
    */

    public function enable(
        Site $site,
        ?int $userId = null
    ): Site {
        return $this->updateProtection($site, [
            'protection_enabled' => true,
            'protection_paused_until' => null,
            'protection_updated_by' => $userId,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar protección
    |--------------------------------------------------------------------------
    */

    public function disable(
        Site $site,
        ?int $userId = null
    ): Site {
        return $this->updateProtection($site, [
            'protection_enabled' => false,
            'protection_paused_until' => null,
            'protection_updated_by' => $userId,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar temporalmente
    |--------------------------------------------------------------------------
    */

    public function pause(
        Site $site,
        int $minutes,
        ?int $userId = null
    ): Site {
        if ($minutes <= 0) {
            throw new InvalidArgumentException(
                'La duración de la pausa debe ser mayor a cero.'
            );
        }

        return DB::transaction(function () use (
            $site,
            $minutes,
            $userId
        ) {
            $current = $this->getLockedSite($site);

            if (! $current->protection_enabled) {
                throw new DomainException(
                    'La protección general está desactivada.'
                );
            }

            $current->update([
                'protection_paused_until' =>
                now()->addMinutes($minutes),

                'protection_updated_by' => $userId,
            ]);

            return $current->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Reanudar protección
    |--------------------------------------------------------------------------
    */

    public function resume(
        Site $site,
        ?int $userId = null
    ): Site {
        return $this->updateProtection($site, [
            'protection_paused_until' => null,
            'protection_updated_by' => $userId,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Alternar protección
    |--------------------------------------------------------------------------
    */

    public function toggle(
        Site $site,
        ?int $userId = null
    ): Site {
        return DB::transaction(function () use (
            $site,
            $userId
        ) {
            $current = $this->getLockedSite($site);

            $current->update([
                'protection_enabled' =>
                ! $current->protection_enabled,

                'protection_paused_until' => null,

                'protection_updated_by' => $userId,
            ]);

            return $current->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen para la interfaz
    |--------------------------------------------------------------------------
    */

    public function getSummary(
        Site $site
    ): array {
        return [
            'site_id' => $site->id,

            'site_active' => $site->is_active,

            'enabled' => $site->protection_enabled,

            'protected' => $this->isProtected($site),

            'status' => $this->getStatus($site),

            'status_label' => $this->getStatusLabel($site),

            'paused_until' =>
            $site->protection_paused_until,

            'updated_by' =>
            $site->protection_updated_by,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Actualización segura
    |--------------------------------------------------------------------------
    */

    protected function updateProtection(
        Site $site,
        array $attributes
    ): Site {
        return DB::transaction(function () use (
            $site,
            $attributes
        ) {
            $current = $this->getLockedSite($site);

            $current->update($attributes);

            return $current->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Validación y bloqueo de instalación
    |--------------------------------------------------------------------------
    */

    protected function getLockedSite(
        Site $site
    ): Site {
        $current = Site::query()
            ->whereKey($site->getKey())
            ->lockForUpdate()
            ->first();

        if (! $current || $current->trashed()) {
            throw new DomainException(
                'La instalación no existe o fue eliminada.'
            );
        }

        if (! $current->is_active) {
            throw new DomainException(
                'La instalación está desactivada.'
            );
        }

        return $current;
    }
}
