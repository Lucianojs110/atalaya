<?php

namespace App\Services\Events;

use App\Jobs\Events\ProcessDeviceEventJob;
use App\Models\Camera;
use App\Models\DeviceEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class DeviceEventIngestionService
{
    /*
    |--------------------------------------------------------------------------
    | Recibir evento
    |--------------------------------------------------------------------------
    */

    public function ingest(
        Camera $camera,
        array $data,
        bool $dispatchProcessing = true
    ): DeviceEvent {

        $validated = $this->validateData($data);

        return DB::transaction(function () use (
            $camera,
            $validated,
            $dispatchProcessing
        ) {

            /*
            |--------------------------------------------------------------------------
            | Validar cámara e instalación
            |--------------------------------------------------------------------------
            */

            $camera = Camera::query()
                ->whereKey($camera->id)
                ->active()
                ->whereHas('device', function ($query) {

                    $query->where('is_active', true)
                        ->whereHas('site', function ($query) {

                            $query->where('is_active', true);
                        });
                })
                ->lockForUpdate()
                ->first();

            if (! $camera) {

                throw new RuntimeException(
                    'La cámara está desactivada o no disponible.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Evitar eventos duplicados
            |--------------------------------------------------------------------------
            */

            $externalId = $validated['external_event_id']
                ?? null;

            if (filled($externalId)) {

                $existing = DeviceEvent::query()
                    ->where('device_id', $camera->device_id)
                    ->where('camera_id', $camera->id)
                    ->where('source', $validated['source'])
                    ->where('external_event_id', $externalId)
                    ->first();

                if ($existing) {

                    return $existing;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Normalizar información
            |--------------------------------------------------------------------------
            */

            $type = $validated['type'];

            $startedAt = isset($validated['started_at'])
                ? Carbon::parse(
                    $validated['started_at']
                )->setTimezone(config('app.timezone'))
                : now();

            $endedAt = isset($validated['ended_at'])
                ? Carbon::parse(
                    $validated['ended_at']
                )->setTimezone(config('app.timezone'))
                : null;

            if ($endedAt && $endedAt->lt($startedAt)) {

                throw new RuntimeException(
                    'La finalización del evento no puede ser anterior al inicio.'
                );
            }

            $status = $endedAt
                ? DeviceEvent::STATUS_ENDED
                : DeviceEvent::STATUS_ACTIVE;

            /*
            |--------------------------------------------------------------------------
            | Registrar evento
            |--------------------------------------------------------------------------
            */

            $event = DeviceEvent::create([

                'device_id' => $camera->device_id,

                'camera_id' => $camera->id,

                'external_event_id' => $externalId,

                'type' => $type,

                'source' => $validated['source'],

                'severity' =>
                $validated['severity']
                    ?? $this->resolveSeverity($type),

                'title' =>
                $validated['title']
                    ?? $this->resolveTitle($type),

                'description' =>
                $validated['description'] ?? null,

                'started_at' => $startedAt,

                'ended_at' => $endedAt,

                'received_at' => now(),

                'status' => $status,

                'snapshot_path' =>
                $validated['snapshot_path'] ?? null,

                'payload' =>
                $validated['payload'] ?? [],

                'metadata' => [

                    'simulated' =>
                    $validated['source'] === 'simulation',

                    'processing_status' =>
                    $dispatchProcessing
                        ? 'pending'
                        : 'waiting_event_end',

                    'processing_attempts' => 0,

                ],

            ]);

            /*
            |--------------------------------------------------------------------------
            | Despachar procesamiento
            |--------------------------------------------------------------------------
            */

            if ($dispatchProcessing) {

                DB::afterCommit(function () use ($event) {

                    Bus::dispatch(
                        new ProcessDeviceEventJob($event->id)
                    );
                });
            }

            return $event;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Finalizar evento activo
    |--------------------------------------------------------------------------
    |
    | Permite cerrar eventos cuyo inicio y finalización
    | se reciben mediante notificaciones independientes.
    |
    */

    public function finish(
        DeviceEvent $event,
        \Carbon\CarbonInterface $endedAt,
        array $payload = []
    ): DeviceEvent {

        if (! $event->exists) {

            throw new RuntimeException(
                'El evento no está registrado.'
            );
        }

        return DB::transaction(function () use (
            $event,
            $endedAt,
            $payload
        ) {

            $event = DeviceEvent::query()
                ->whereKey($event->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
            |--------------------------------------------------------------------------
            | Evitar finalizaciones duplicadas
            |--------------------------------------------------------------------------
            */

            if (! $event->isActive()) {

                return $event;
            }

            $endedAt = $endedAt->copy()
                ->setTimezone(config('app.timezone'));

            if ($endedAt->lt($event->started_at)) {

                throw new RuntimeException(
                    'La finalización del evento no puede ser anterior al inicio.'
                );
            }

            $metadata = $event->metadata ?? [];

            $dispatchProcessing =
                ($metadata['processing_status'] ?? null)
                === 'waiting_event_end';

            /*
            |--------------------------------------------------------------------------
            | Finalizar evento
            |--------------------------------------------------------------------------
            */

            $event->markEnded($endedAt);

            if (! empty($payload)) {

                $event->update([

                    'payload' => array_merge(
                        $event->payload ?? [],
                        [
                            'end_event' => $payload,
                        ]
                    ),

                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Activar procesamiento pendiente
            |--------------------------------------------------------------------------
            */

            if ($dispatchProcessing) {

                $event->update([

                    'metadata' => array_merge(
                        $metadata,
                        [

                            'processing_status' => 'pending',

                            'event_ended_at' =>
                            $endedAt->toIso8601String(),

                        ]
                    ),

                ]);

                DB::afterCommit(function () use ($event) {

                    Bus::dispatch(
                        new ProcessDeviceEventJob($event->id)
                    );
                });
            }

            return $event->refresh();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Simular detección
    |--------------------------------------------------------------------------
    */

    public function simulate(
        Camera $camera,
        string $type = DeviceEvent::TYPE_PERSON
    ): DeviceEvent {

        $now = now();

        return $this->ingest($camera, [

            'type' => $type,

            'source' => 'simulation',

            'external_event_id' =>
            'simulation-' . \Illuminate\Support\Str::uuid(),

            'started_at' => $now->toIso8601String(),

            'ended_at' => $now->toIso8601String(),

            'description' =>
            'Evento simulado para pruebas de Atalaya.',

            'payload' => [
                'simulated' => true,
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Validar datos recibidos
    |--------------------------------------------------------------------------
    */

    protected function validateData(
        array $data
    ): array {

        return Validator::make($data, [

            'type' => [
                'required',
                'string',
                Rule::in(
                    array_keys($this->availableTypes())
                ),
            ],

            'source' => [
                'required',
                'string',
                'max:50',
            ],

            'external_event_id' => [
                'nullable',
                'string',
                'max:255',
            ],

            'severity' => [
                'nullable',
                Rule::in([
                    DeviceEvent::SEVERITY_INFO,
                    DeviceEvent::SEVERITY_WARNING,
                    DeviceEvent::SEVERITY_CRITICAL,
                ]),
            ],

            'title' => [
                'nullable',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'started_at' => [
                'nullable',
                'date',
            ],

            'ended_at' => [
                'nullable',
                'date',
            ],

            'snapshot_path' => [
                'nullable',
                'string',
                'max:255',
            ],

            'payload' => [
                'nullable',
                'array',
            ],

        ])->validate();
    }

    /*
    |--------------------------------------------------------------------------
    | Tipos de eventos disponibles
    |--------------------------------------------------------------------------
    */

    public function availableTypes(): array
    {
        return [

            DeviceEvent::TYPE_MOTION =>
            'Movimiento detectado',

            DeviceEvent::TYPE_PERSON =>
            'Persona detectada',

            DeviceEvent::TYPE_VEHICLE =>
            'Vehículo detectado',

            DeviceEvent::TYPE_LINE_CROSSING =>
            'Cruce de línea',

            DeviceEvent::TYPE_INTRUSION =>
            'Intrusión detectada',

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

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver título
    |--------------------------------------------------------------------------
    */

    protected function resolveTitle(
        string $type
    ): string {

        return $this->availableTypes()[$type]
            ?? 'Evento detectado';
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver gravedad
    |--------------------------------------------------------------------------
    */

    protected function resolveSeverity(
        string $type
    ): string {

        return match ($type) {

            DeviceEvent::TYPE_INTRUSION,
            DeviceEvent::TYPE_TAMPERING,
            DeviceEvent::TYPE_ALARM_INPUT,
            DeviceEvent::TYPE_STORAGE_ERROR =>
            DeviceEvent::SEVERITY_CRITICAL,

            DeviceEvent::TYPE_PERSON,
            DeviceEvent::TYPE_LINE_CROSSING,
            DeviceEvent::TYPE_VIDEO_LOSS,
            DeviceEvent::TYPE_DEVICE_OFFLINE =>
            DeviceEvent::SEVERITY_WARNING,

            default =>
            DeviceEvent::SEVERITY_INFO,
        };
    }
}
