<?php

namespace App\Services\Protection;

use App\Models\Camera;
use App\Models\CameraProtectionEventType;
use App\Models\DeviceEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

class ProtectionEventTypeService
{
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
    | Tipos de eventos disponibles
    |--------------------------------------------------------------------------
    */

    public function getAvailableTypes(Camera $camera): array
    {
        return $this->protectionService
            ->getAvailableEventTypes($camera);
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener configuraciones existentes
    |--------------------------------------------------------------------------
    */

    public function getConfiguredTypes(
        Camera $camera,
        User $actor
    ): Collection {
        $this->authorizeManagement($camera, $actor);

        $settings = $this->protectionService
            ->getSettings($camera);

        if (! $settings) {
            return collect();
        }

        return $settings->eventTypes()
            ->orderBy('event_type')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener configuración para la interfaz
    |--------------------------------------------------------------------------
    */

    public function getConfiguration(
        Camera $camera,
        User $actor
    ): array {
        $this->authorizeManagement($camera, $actor);

        $available = $this->getAvailableTypes($camera);

        $settings = $this->protectionService
            ->getSettings($camera);

        $configured = $settings
            ? $settings->eventTypes()->get()->keyBy('event_type')
            : collect();

        $result = [];

        foreach ($available as $type => $label) {

            $configuration = $configured->get($type);

            $result[] = [
                'id' => $configuration?->id,

                'event_type' => $type,

                'label' => $label,

                'is_enabled' =>
                $configuration?->is_enabled ?? false,

                'notify' =>
                $configuration?->notify ?? true,

                'trigger_siren' =>
                $configuration?->trigger_siren ?? false,

                'trigger_recording' =>
                $configuration?->trigger_recording ?? false,

                'cooldown_seconds' =>
                $configuration?->cooldown_seconds,

                'effective_cooldown_seconds' =>
                $configuration?->cooldown_seconds
                    ?? $settings?->cooldown_seconds
                    ?? 60,

                'supports_siren' =>
                (bool) $camera->supports_siren,

                'supported' => true,
            ];
        }

        // Conservar configuraciones anteriores aunque
        // la cámara ya no informe esa capacidad.

        foreach ($configured as $type => $configuration) {

            if (array_key_exists($type, $available)) {
                continue;
            }

            $result[] = [
                'id' => $configuration->id,

                'event_type' => $type,

                'label' => $this->getTypeLabel($type),

                'is_enabled' =>
                $configuration->is_enabled,

                'notify' =>
                $configuration->notify,

                'trigger_siren' =>
                $configuration->trigger_siren,

                'trigger_recording' =>
                $configuration->trigger_recording,

                'cooldown_seconds' =>
                $configuration->cooldown_seconds,

                'effective_cooldown_seconds' =>
                $configuration->cooldown_seconds
                    ?? $settings?->cooldown_seconds
                    ?? 60,

                'supports_siren' =>
                (bool) $camera->supports_siren,

                'supported' => false,
            ];
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración individual
    |--------------------------------------------------------------------------
    */

    public function save(
        Camera $camera,
        string $eventType,
        array $data,
        User $actor
    ): CameraProtectionEventType {
        $this->authorizeManagement($camera, $actor);

        return DB::transaction(function () use (
            $camera,
            $eventType,
            $data,
            $actor
        ) {
            $settings = $this->protectionService
                ->getOrCreateSettings($camera);

            $settings = $settings->newQuery()
                ->whereKey($settings->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = $settings->eventTypes()
                ->where('event_type', $eventType)
                ->first();

            $attributes = array_merge(
                [
                    'is_enabled' => false,
                    'notify' => true,
                    'trigger_siren' => false,
                    'trigger_recording' => false,
                    'cooldown_seconds' => null,
                ],
                $existing?->only([
                    'is_enabled',
                    'notify',
                    'trigger_siren',
                    'trigger_recording',
                    'cooldown_seconds',
                ]) ?? [],
                $data
            );

            $validated = $this->validateData(
                $camera,
                $eventType,
                $attributes,
                $existing !== null
            );

            $configuration = $settings->eventTypes()
                ->updateOrCreate(
                    [
                        'event_type' => $eventType,
                    ],
                    $validated
                );

            $settings->update([
                'updated_by' => $actor->id,
            ]);

            return $configuration->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar múltiples configuraciones
    |--------------------------------------------------------------------------
    */

    public function saveMany(
        Camera $camera,
        array $events,
        User $actor
    ): Collection {
        $this->authorizeManagement($camera, $actor);

        Validator::make(
            ['events' => $events],
            [
                'events' => ['array'],
                'events.*' => ['required', 'array'],
                'events.*.event_type' => [
                    'required',
                    'string',
                    'max:50',
                    'distinct',
                ],
            ]
        )->validate();

        return DB::transaction(function () use (
            $camera,
            $events,
            $actor
        ) {
            $result = collect();

            foreach ($events as $event) {

                $configuration = $this->save(
                    $camera,
                    $event['event_type'],
                    $event,
                    $actor
                );

                $result->push($configuration);
            }

            return $result;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Habilitar evento
    |--------------------------------------------------------------------------
    */

    public function enable(
        Camera $camera,
        string $eventType,
        User $actor
    ): CameraProtectionEventType {
        return $this->save(
            $camera,
            $eventType,
            [
                'is_enabled' => true,
            ],
            $actor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Deshabilitar evento
    |--------------------------------------------------------------------------
    */

    public function disable(
        Camera $camera,
        string $eventType,
        User $actor
    ): CameraProtectionEventType {
        return $this->save(
            $camera,
            $eventType,
            [
                'is_enabled' => false,
            ],
            $actor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validar configuración
    |--------------------------------------------------------------------------
    */

    protected function validateData(
        Camera $camera,
        string $eventType,
        array $data,
        bool $exists = false
    ): array {
        $available = array_keys(
            $this->getAvailableTypes($camera)
        );

        $validated = Validator::make(
            $data,
            [
                'is_enabled' => [
                    'required',
                    'boolean',
                ],

                'notify' => [
                    'required',
                    'boolean',
                ],

                'trigger_siren' => [
                    'required',
                    'boolean',
                ],

                'trigger_recording' => [
                    'required',
                    'boolean',
                ],

                'cooldown_seconds' => [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:86400',
                ],
            ]
        )->validate();

        /*
        |--------------------------------------------------------------------------
        | Validar compatibilidad del evento
        |--------------------------------------------------------------------------
        */

        if (! in_array($eventType, $available, true)) {

            // Permitir desactivar una configuración
            // existente que dejó de ser compatible.

            if (! $exists || $validated['is_enabled']) {

                throw ValidationException::withMessages([
                    'event_type' =>
                    'La cámara no soporta este tipo de evento.',
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar compatibilidad de sirena
        |--------------------------------------------------------------------------
        */

        if (
            $validated['is_enabled']
            && $validated['trigger_siren']
            && ! $camera->supports_siren
        ) {
            throw ValidationException::withMessages([
                'trigger_siren' =>
                'La cámara no soporta activación de sirena.',
            ]);
        }

        return $validated;
    }

    /*
    |--------------------------------------------------------------------------
    | Etiquetas de eventos
    |--------------------------------------------------------------------------
    */

    public function getTypeLabel(
        string $eventType
    ): string {
        return match ($eventType) {

            DeviceEvent::TYPE_MOTION =>
            'Movimiento',

            DeviceEvent::TYPE_PERSON =>
            'Detección de personas',

            DeviceEvent::TYPE_VEHICLE =>
            'Detección de vehículos',

            DeviceEvent::TYPE_LINE_CROSSING =>
            'Cruce de línea',

            DeviceEvent::TYPE_INTRUSION =>
            'Intrusión',

            DeviceEvent::TYPE_TAMPERING =>
            'Manipulación de cámara',

            DeviceEvent::TYPE_VIDEO_LOSS =>
            'Pérdida de video',

            DeviceEvent::TYPE_DEVICE_OFFLINE =>
            'Dispositivo desconectado',

            DeviceEvent::TYPE_DEVICE_ONLINE =>
            'Dispositivo conectado',

            DeviceEvent::TYPE_ALARM_INPUT =>
            'Entrada de alarma',

            DeviceEvent::TYPE_STORAGE_ERROR =>
            'Error de almacenamiento',

            default =>
            ucfirst(
                str_replace(
                    ['_', '-'],
                    ' ',
                    $eventType
                )
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Validar permisos
    |--------------------------------------------------------------------------
    */

    protected function authorizeManagement(
        Camera $camera,
        User $actor
    ): void {
        $current = Camera::query()
            ->whereKey($camera->id)
            ->first();

        $device = $current?->device;

        $site = $device?->site;

        if (
            ! $current
            || $current->trashed()
            || ! $device
            || $device->trashed()
            || ! $site
            || $site->trashed()
        ) {
            throw new AuthorizationException(
                'La cámara no está disponible.'
            );
        }

        if ($actor->isSuperAdmin()) {
            return;
        }

        if (
            $site->is_active
            && $site->isOwnedBy($actor)
        ) {
            return;
        }

        throw new AuthorizationException(
            'No tenés permisos para configurar esta cámara.'
        );
    }
}
