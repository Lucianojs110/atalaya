<?php

namespace App\Services\Protection;

use App\Models\Camera;
use App\Models\CameraProtectionSetting;
use App\Models\CameraProtectionEventType;
use App\Models\DeviceEvent;
use Carbon\CarbonInterface;

class CameraProtectionService
{
    /*
    |--------------------------------------------------------------------------
    | Estados de protección
    |--------------------------------------------------------------------------
    */

    public const STATUS_PROTECTED = 'protected';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_OUTSIDE_SCHEDULE = 'outside_schedule';
    public const STATUS_CAMERA_DISABLED = 'camera_disabled';
    public const STATUS_DEVICE_DISABLED = 'device_disabled';
    public const STATUS_SITE_DISABLED = 'site_disabled';
    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_SITE_PROTECTION_DISABLED =
    'site_protection_disabled';

    public const STATUS_SITE_PROTECTION_PAUSED =
    'site_protection_paused';

    /*
    |--------------------------------------------------------------------------
    | Dependencias
    |--------------------------------------------------------------------------
    */

    public function __construct(
        protected SiteProtectionService $siteProtectionService,
        protected ProtectionScheduleService $scheduleService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Configuración
    |--------------------------------------------------------------------------
    */

    public function getSettings(
        Camera $camera
    ): ?CameraProtectionSetting {
        return $camera->protectionSetting()->first();
    }

    public function getOrCreateSettings(
        Camera $camera
    ): CameraProtectionSetting {
        if ($camera->trashed()) {
            throw new \DomainException(
                'La cámara fue eliminada.'
            );
        }

        return $camera->protectionSetting()->firstOrCreate([]);
    }

    /*
    |--------------------------------------------------------------------------
    | Estado operativo
    |--------------------------------------------------------------------------
    */

    public function getStatus(
        Camera $camera,
        ?CarbonInterface $date = null
    ): string {
        $date ??= now();

        if ($camera->trashed() || ! $camera->is_active) {
            return self::STATUS_CAMERA_DISABLED;
        }

        $device = $camera->device()->first();

        if (
            ! $device
            || $device->trashed()
            || ! $device->is_active
        ) {
            return self::STATUS_DEVICE_DISABLED;
        }

        $site = $device->site()->first();

        if (
            ! $site
            || $site->trashed()
            || ! $site->is_active
        ) {
            return self::STATUS_SITE_DISABLED;
        }

        /*
        |--------------------------------------------------------------------------
        | Protección general de la instalación
        |--------------------------------------------------------------------------
        */

        $siteStatus = $this->siteProtectionService
            ->getStatus($site, $date);

        if (
            $siteStatus
            === SiteProtectionService::STATUS_DISABLED
        ) {
            return self::STATUS_SITE_PROTECTION_DISABLED;
        }

        if (
            $siteStatus
            === SiteProtectionService::STATUS_PAUSED
        ) {
            return self::STATUS_SITE_PROTECTION_PAUSED;
        }

        if (
            $siteStatus
            !== SiteProtectionService::STATUS_PROTECTED
        ) {
            return self::STATUS_SITE_DISABLED;
        }

        /*
        |--------------------------------------------------------------------------
        | Protección individual
        |--------------------------------------------------------------------------
        */

        $settings = $this->getSettings($camera);

        if (! $settings) {
            return self::STATUS_NOT_CONFIGURED;
        }

        if (! $settings->is_enabled) {
            return self::STATUS_DISABLED;
        }

        if (
            $settings->paused_until
            && $settings->paused_until->gt($date)
        ) {
            return self::STATUS_PAUSED;
        }

        if ($settings->isAlways()) {
            return self::STATUS_PROTECTED;
        }

        if ($settings->isScheduled()) {

            $matches = $this->scheduleService
                ->matches($settings, $date);

            return $matches
                ? self::STATUS_PROTECTED
                : self::STATUS_OUTSIDE_SCHEDULE;
        }

        return self::STATUS_DISABLED;
    }

    public function isProtected(
        Camera $camera,
        ?CarbonInterface $date = null
    ): bool {
        return $this->getStatus($camera, $date)
            === self::STATUS_PROTECTED;
    }

    /*
    |--------------------------------------------------------------------------
    | Etiquetas
    |--------------------------------------------------------------------------
    */

    public function getStatusLabel(
        Camera $camera
    ): string {
        return $this->resolveStatusLabel(
            $this->getStatus($camera)
        );
    }

    protected function resolveStatusLabel(
        string $status
    ): string {
        return match ($status) {

            self::STATUS_PROTECTED =>
            'Protección activa',

            self::STATUS_DISABLED =>
            'Protección desactivada',

            self::STATUS_PAUSED =>
            'Protección pausada',

            self::STATUS_OUTSIDE_SCHEDULE =>
            'Fuera del horario de protección',

            self::STATUS_CAMERA_DISABLED =>
            'Cámara desactivada',

            self::STATUS_DEVICE_DISABLED =>
            'Dispositivo desactivado',

            self::STATUS_SITE_DISABLED =>
            'Instalación desactivada',

            self::STATUS_SITE_PROTECTION_DISABLED =>
            'Protección general desactivada',

            self::STATUS_SITE_PROTECTION_PAUSED =>
            'Protección general pausada',

            self::STATUS_NOT_CONFIGURED =>
            'Protección sin configurar',

            default =>
            'Estado desconocido',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Activación y desactivación de protección
    |--------------------------------------------------------------------------
    */

    public function enable(
        Camera $camera,
        ?int $userId = null
    ): CameraProtectionSetting {
        $settings = $this->getOrCreateSettings($camera);

        $settings->enable($userId);

        return $settings->refresh();
    }

    public function disable(
        Camera $camera,
        ?int $userId = null
    ): CameraProtectionSetting {
        $settings = $this->getOrCreateSettings($camera);

        $settings->disable($userId);

        return $settings->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Pausa temporal
    |--------------------------------------------------------------------------
    */

    public function pause(
        Camera $camera,
        int $minutes,
        ?int $userId = null
    ): CameraProtectionSetting {
        $settings = $this->getOrCreateSettings($camera);

        $settings->pause($minutes, $userId);

        return $settings->refresh();
    }

    public function resume(
        Camera $camera,
        ?int $userId = null
    ): CameraProtectionSetting {
        $settings = $this->getOrCreateSettings($camera);

        $settings->resume($userId);

        return $settings->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Tipos de eventos
    |--------------------------------------------------------------------------
    */

    public function getEventConfiguration(
        Camera $camera,
        string $eventType
    ): ?CameraProtectionEventType {
        $settings = $this->getSettings($camera);

        if (! $settings) {
            return null;
        }

        return $settings->eventTypes()
            ->ofType($eventType)
            ->enabled()
            ->first();
    }

    public function isEventEnabled(
        Camera $camera,
        string $eventType
    ): bool {
        return $this->getEventConfiguration(
            $camera,
            $eventType
        ) !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Evaluación de eventos
    |--------------------------------------------------------------------------
    */

    public function shouldProcessEvent(
        DeviceEvent $event
    ): bool {
        $camera = $event->camera()->first();

        if (! $camera) {
            return false;
        }

        if (
            (int) $camera->device_id
            !== (int) $event->device_id
        ) {
            return false;
        }

        // La protección debe estar activa actualmente.

        if (! $this->isProtected($camera)) {
            return false;
        }

        // El evento debe pertenecer a un horario protegido.

        if (
            $event->started_at
            && ! $this->isProtected(
                $camera,
                $event->started_at
            )
        ) {
            return false;
        }

        return $this->isEventEnabled(
            $camera,
            $event->type
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Notificaciones
    |--------------------------------------------------------------------------
    */

    public function shouldNotify(
        DeviceEvent $event
    ): bool {
        if (! $this->shouldProcessEvent($event)) {
            return false;
        }

        $camera = $event->camera()->first();

        if (! $camera) {
            return false;
        }

        $configuration = $this->getEventConfiguration(
            $camera,
            $event->type
        );

        return $configuration?->shouldNotify()
            ?? false;
    }

    /*
    |--------------------------------------------------------------------------
    | Activación automática de sirena
    |--------------------------------------------------------------------------
    */

    public function shouldTriggerSiren(
        DeviceEvent $event
    ): bool {
        if (! $this->shouldProcessEvent($event)) {
            return false;
        }

        $camera = $event->camera()->first();

        if (! $camera || ! $camera->supports_siren) {
            return false;
        }

        $settings = $this->getSettings($camera);

        if (! $settings || ! $settings->auto_siren) {
            return false;
        }

        $configuration = $this->getEventConfiguration(
            $camera,
            $event->type
        );

        return $configuration?->shouldTriggerSiren()
            ?? false;
    }

    /*
    |--------------------------------------------------------------------------
    | Grabaciones por eventos
    |--------------------------------------------------------------------------
    */

    public function shouldTriggerRecording(
        DeviceEvent $event
    ): bool {
        if (! $this->shouldProcessEvent($event)) {
            return false;
        }

        $camera = $event->camera()->first();

        if (! $camera) {
            return false;
        }

        $configuration = $this->getEventConfiguration(
            $camera,
            $event->type
        );

        return $configuration?->shouldTriggerRecording()
            ?? false;
    }

    /*
    |--------------------------------------------------------------------------
    | Destinatarios
    |--------------------------------------------------------------------------
    */

    public function getRecipients(
        Camera $camera
    ): \Illuminate\Support\Collection {
        $settings = $this->getSettings($camera);

        if (! $settings) {
            return collect();
        }

        return $settings->recipients()
            ->active()
            ->with('user')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Capacidades de la cámara
    |--------------------------------------------------------------------------
    */

    public function getAvailableEventTypes(
        Camera $camera
    ): array {
        $types = [];

        if ($camera->supports_motion_detection) {
            $types[DeviceEvent::TYPE_MOTION] =
                'Movimiento';
        }

        if ($camera->supports_person_detection) {
            $types[DeviceEvent::TYPE_PERSON] =
                'Personas';
        }

        if ($camera->supports_vehicle_detection) {
            $types[DeviceEvent::TYPE_VEHICLE] =
                'Vehículos';
        }

        return $types;
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen para la interfaz
    |--------------------------------------------------------------------------
    */

    public function getSummary(
        Camera $camera
    ): array {
        $settings = $this->getSettings($camera);

        $status = $this->getStatus($camera);

        return [
            'camera_id' => $camera->id,

            'camera_active' => (bool) $camera->is_active,

            'configured' => $settings !== null,

            'enabled' => $settings?->is_enabled ?? false,

            'protected' =>
            $status === self::STATUS_PROTECTED,

            'status' => $status,

            'status_label' =>
            $this->resolveStatusLabel($status),

            'mode' =>
            $settings?->mode
                ?? CameraProtectionSetting::MODE_ALWAYS,

            'paused_until' =>
            $settings?->paused_until,

            'cooldown_seconds' =>
            $settings?->cooldown_seconds ?? 60,

            // Configuración de notificaciones

            'include_snapshot' =>
            $settings?->include_snapshot ?? true,

            'include_clip' =>
            $settings?->include_clip ?? true,

            // Configuración de sirena

            'auto_siren' =>
            $settings?->auto_siren ?? false,

            'siren_duration_seconds' =>
            $settings?->siren_duration_seconds ?? 30,

            // Capacidades de la cámara

            'supports_siren' =>
            (bool) $camera->supports_siren,

            'supports_light' =>
            (bool) $camera->supports_light,

            'supports_motion_detection' =>
            (bool) $camera->supports_motion_detection,

            'supports_person_detection' =>
            (bool) $camera->supports_person_detection,

            'supports_vehicle_detection' =>
            (bool) $camera->supports_vehicle_detection,

            'supports_ptz' =>
            (bool) $camera->supports_ptz,

            'has_audio' =>
            (bool) $camera->has_audio,

            // Eventos

            'available_event_types' =>
            $this->getAvailableEventTypes($camera),

            'enabled_event_types' => $settings
                ? $settings->eventTypes()
                ->enabled()
                ->pluck('event_type')
                ->toArray()
                : [],

            // Destinatarios

            'recipients_count' => $settings
                ? $settings->recipients()
                ->active()
                ->count()
                : 0,

            // Horarios

            'schedules_count' => $settings
                ? $settings->schedules()
                ->where('is_active', true)
                ->count()
                : 0,
        ];
    }
}
