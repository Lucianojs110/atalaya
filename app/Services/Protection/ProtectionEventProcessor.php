<?php

namespace App\Services\Protection;

use App\Models\DeviceEvent;

class ProtectionEventProcessor
{
    /*
    |--------------------------------------------------------------------------
    | Estados de procesamiento
    |--------------------------------------------------------------------------
    */

    public const STATUS_ELIGIBLE = 'eligible';
    public const STATUS_IGNORED = 'ignored';

    /*
    |--------------------------------------------------------------------------
    | Dependencias
    |--------------------------------------------------------------------------
    */

    public function __construct(
        protected CameraProtectionService $protectionService,
        protected ProtectionCooldownService $cooldownService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Evaluar evento
    |--------------------------------------------------------------------------
    */

    public function evaluate(DeviceEvent $event): array
    {
        $result = $this->defaultResult($event);

        if (! $event->exists) {
            $result['reason'] = 'event_not_persisted';

            return $result;
        }

        $camera = $event->camera()->first();

        if (! $camera) {
            $result['reason'] = 'camera_not_found';

            return $result;
        }

        $result['camera_id'] = $camera->id;

        if (
            (int) $camera->device_id
            !== (int) $event->device_id
        ) {
            $result['reason'] = 'device_mismatch';

            return $result;
        }

        /*
        |--------------------------------------------------------------------------
        | Estado actual de protección
        |--------------------------------------------------------------------------
        */

        $status = $this->protectionService
            ->getStatus($camera);

        $result['protection_status'] = $status;

        if (
            $status
            !== CameraProtectionService::STATUS_PROTECTED
        ) {
            $result['reason'] = $status;

            return $result;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar horario del evento
        |--------------------------------------------------------------------------
        */

        if (
            $event->started_at
            && ! $this->protectionService->isProtected(
                $camera,
                $event->started_at
            )
        ) {
            $result['reason'] = 'event_outside_protection';

            return $result;
        }

        /*
        |--------------------------------------------------------------------------
        | Configuración del tipo de evento
        |--------------------------------------------------------------------------
        */

        $configuration = $this->protectionService
            ->getEventConfiguration(
                $camera,
                $event->type
            );

        if (! $configuration) {
            $result['reason'] = 'event_type_disabled';

            return $result;
        }

        $settings = $this->protectionService
            ->getSettings($camera);

        if (! $settings) {
            $result['reason'] = 'protection_not_configured';

            return $result;
        }

        /*
        |--------------------------------------------------------------------------
        | Configuración general
        |--------------------------------------------------------------------------
        */

        $result['protection_setting_id'] = $settings->id;

        $result['include_snapshot'] =
            (bool) $settings->include_snapshot;

        $result['siren_duration_seconds'] =
            (int) $settings->siren_duration_seconds;

        $result['cooldown_seconds'] =
            $this->cooldownService->getCooldownSeconds(
                $camera,
                $event->type
            );

        /*
        |--------------------------------------------------------------------------
        | Evaluar notificaciones
        |--------------------------------------------------------------------------
        */

        if ($configuration->shouldNotify()) {

            $recipients = $this->protectionService
                ->getRecipients($camera);

            $result['recipients_count'] =
                $recipients->count();

            if ($recipients->isNotEmpty()) {

                $result['actions']['notification'] =
                    $this->evaluateAction(
                        $event,
                        ProtectionCooldownService::ACTION_NOTIFICATION
                    );
            } else {

                $result['actions']['notification']['reason'] =
                    'no_recipients';
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Evaluar sirena automática
        |--------------------------------------------------------------------------
        */

        if (
            $settings->auto_siren
            && $configuration->shouldTriggerSiren()
        ) {
            $result['actions']['siren'] =
                $this->evaluateAction(
                    $event,
                    ProtectionCooldownService::ACTION_SIREN
                );
        }

        /*
        |--------------------------------------------------------------------------
        | Evaluar grabación automática
        |--------------------------------------------------------------------------
        */

        if ($configuration->shouldTriggerRecording()) {

            $result['actions']['recording'] =
                $this->evaluateAction(
                    $event,
                    ProtectionCooldownService::ACTION_RECORDING
                );
        }

        /*
        |--------------------------------------------------------------------------
        | Resultado final
        |--------------------------------------------------------------------------
        */

        $hasActions = collect($result['actions'])
            ->contains(
                fn(array $action) => $action['allowed']
            );

        $result['status'] = $hasActions
            ? self::STATUS_ELIGIBLE
            : self::STATUS_IGNORED;

        $result['reason'] = $hasActions
            ? null
            : 'no_available_actions';

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Evaluar una acción
    |--------------------------------------------------------------------------
    */

    protected function evaluateAction(
        DeviceEvent $event,
        string $action
    ): array {
        $camera = $event->camera()->first();

        if (! $camera) {
            return [
                'allowed' => false,
                'reason' => 'camera_not_found',
                'remaining_seconds' => 0,
            ];
        }

        $remaining = $this->cooldownService
            ->getRemainingSeconds(
                $camera,
                $event->type,
                $action
            );

        if ($remaining > 0) {
            return [
                'allowed' => false,
                'reason' => 'cooldown',
                'remaining_seconds' => $remaining,
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'remaining_seconds' => 0,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Reservar ejecución de una acción
    |--------------------------------------------------------------------------
    */

    public function acquireAction(
        DeviceEvent $event,
        string $action
    ): bool {
        if (! $event->exists) {
            return false;
        }

        $evaluation = $this->evaluate($event);

        if (
            ! isset($evaluation['actions'][$action])
            || ! $evaluation['actions'][$action]['allowed']
        ) {
            return false;
        }

        return $this->cooldownService
            ->acquireForEvent(
                $event,
                $action
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Resultado inicial
    |--------------------------------------------------------------------------
    */

    protected function defaultResult(
        DeviceEvent $event
    ): array {
        return [
            'event_id' => $event->id,

            'event_type' => $event->type,

            'device_id' => $event->device_id,

            'camera_id' => $event->camera_id,

            'protection_setting_id' => null,

            'protection_status' => null,

            'status' => self::STATUS_IGNORED,

            'reason' => null,

            'include_snapshot' => false,

            'siren_duration_seconds' => 0,

            'cooldown_seconds' => 0,

            'recipients_count' => 0,

            'actions' => [

                'notification' => [
                    'allowed' => false,
                    'reason' => 'disabled',
                    'remaining_seconds' => 0,
                ],

                'siren' => [
                    'allowed' => false,
                    'reason' => 'disabled',
                    'remaining_seconds' => 0,
                ],

                'recording' => [
                    'allowed' => false,
                    'reason' => 'disabled',
                    'remaining_seconds' => 0,
                ],
            ],
        ];
    }
}
