<?php

namespace App\Services\Protection;

use App\Models\Camera;
use App\Models\DeviceEvent;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class ProtectionCooldownService
{
    /*
    |--------------------------------------------------------------------------
    | Acciones disponibles
    |--------------------------------------------------------------------------
    */

    public const ACTION_NOTIFICATION = 'notification';
    public const ACTION_SIREN = 'siren';
    public const ACTION_RECORDING = 'recording';

    /*
    |--------------------------------------------------------------------------
    | Dependencias
    |--------------------------------------------------------------------------
    */

    public function __construct(
        protected CameraProtectionService $protectionService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Obtener intervalo de protección
    |--------------------------------------------------------------------------
    */

    public function getCooldownSeconds(
        Camera $camera,
        string $eventType
    ): int {
        $settings = $this->protectionService
            ->getSettings($camera);

        if (! $settings) {
            return 0;
        }

        $configuration = $this->protectionService
            ->getEventConfiguration(
                $camera,
                $eventType
            );

        return max(
            0,
            (int) (
                $configuration?->cooldown_seconds
                ?? $settings->cooldown_seconds
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar intervalo activo
    |--------------------------------------------------------------------------
    */

    public function isOnCooldown(
        Camera $camera,
        string $eventType,
        string $action = self::ACTION_NOTIFICATION
    ): bool {
        return $this->getRemainingSeconds(
            $camera,
            $eventType,
            $action
        ) > 0;
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener segundos restantes
    |--------------------------------------------------------------------------
    */

    public function getRemainingSeconds(
        Camera $camera,
        string $eventType,
        string $action = self::ACTION_NOTIFICATION
    ): int {
        $key = $this->getCacheKey(
            $camera,
            $eventType,
            $action
        );

        $expiresAt = Cache::get($key);

        if (! is_numeric($expiresAt)) {
            return 0;
        }

        return max(
            0,
            (int) $expiresAt - now()->timestamp
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar y reservar intervalo
    |--------------------------------------------------------------------------
    */

    public function acquire(
        Camera $camera,
        string $eventType,
        string $action = self::ACTION_NOTIFICATION
    ): bool {
        $this->validateAction($action);

        if (! $this->protectionService->isProtected($camera)) {
            return false;
        }

        if (
            ! $this->protectionService->isEventEnabled(
                $camera,
                $eventType
            )
        ) {
            return false;
        }

        $seconds = $this->getCooldownSeconds(
            $camera,
            $eventType
        );

        // Un intervalo de cero deshabilita el cooldown.

        if ($seconds === 0) {
            return true;
        }

        $key = $this->getCacheKey(
            $camera,
            $eventType,
            $action
        );

        $expiresAt = now()->timestamp + $seconds;

        // Cache::add permite reservar el intervalo
        // únicamente cuando la clave todavía no existe.

        return Cache::add(
            $key,
            $expiresAt,
            $seconds
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reservar intervalo desde un evento
    |--------------------------------------------------------------------------
    */

    public function acquireForEvent(
        DeviceEvent $event,
        string $action = self::ACTION_NOTIFICATION
    ): bool {
        $this->validateAction($action);

        $camera = $event->camera()->first();

        if (! $camera) {
            return false;
        }

        $allowed = match ($action) {

            self::ACTION_NOTIFICATION =>
            $this->protectionService
                ->shouldNotify($event),

            self::ACTION_SIREN =>
            $this->protectionService
                ->shouldTriggerSiren($event),

            self::ACTION_RECORDING =>
            $this->protectionService
                ->shouldTriggerRecording($event),

            default => false,
        };

        if (! $allowed) {
            return false;
        }

        return $this->acquire(
            $camera,
            $event->type,
            $action
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen del intervalo
    |--------------------------------------------------------------------------
    */

    public function getSummary(
        Camera $camera,
        string $eventType
    ): array {
        $actions = [];

        foreach ($this->getAvailableActions() as $action) {

            $remaining = $this->getRemainingSeconds(
                $camera,
                $eventType,
                $action
            );

            $actions[$action] = [
                'on_cooldown' => $remaining > 0,
                'remaining_seconds' => $remaining,
            ];
        }

        return [
            'camera_id' => $camera->id,

            'event_type' => $eventType,

            'cooldown_seconds' =>
            $this->getCooldownSeconds(
                $camera,
                $eventType
            ),

            'actions' => $actions,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Acciones disponibles
    |--------------------------------------------------------------------------
    */

    public function getAvailableActions(): array
    {
        return [
            self::ACTION_NOTIFICATION,
            self::ACTION_SIREN,
            self::ACTION_RECORDING,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Validación de acciones
    |--------------------------------------------------------------------------
    */

    protected function validateAction(
        string $action
    ): void {
        if (
            ! in_array(
                $action,
                $this->getAvailableActions(),
                true
            )
        ) {
            throw new InvalidArgumentException(
                "Acción de protección inválida: {$action}"
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Generar clave de caché
    |--------------------------------------------------------------------------
    */

    protected function getCacheKey(
        Camera $camera,
        string $eventType,
        string $action
    ): string {
        $this->validateAction($action);

        return sprintf(
            'atalaya:protection:cooldown:camera:%d:event:%s:action:%s',
            $camera->id,
            hash('sha256', $eventType),
            $action
        );
    }
}
