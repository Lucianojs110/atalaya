<?php

namespace App\Services\Events;

use App\Models\Camera;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Services\Protection\CameraProtectionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DahuaEventService
{
    public function __construct(
        protected DeviceEventIngestionService $ingestionService,
        protected CameraProtectionService $protectionService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Recibir evento Dahua
    |--------------------------------------------------------------------------
    */

    public function ingest(
        Device $device,
        array $payload
    ): array {

        if ($device->brand !== 'dahua') {
            return $this->ignored('invalid_device_brand');
        }

        if (
            $device->trashed()
            || ! $device->is_active
            || ! $device->site?->is_active
        ) {
            return $this->ignored('device_not_available');
        }

        $data = $this->normalizePayload($payload);

        $type = $this->resolveEventType(
            $data['code']
        );

        if (! $type) {

            return $this->ignored(
                'unsupported_event_type',
                [
                    'code' => $data['code'],
                ]
            );
        }

        if (! in_array(
            $data['action'],
            ['start', 'stop'],
            true
        )) {

            return $this->ignored(
                'unsupported_event_action',
                [
                    'action' => $data['action'],
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Identificar cámara
        |--------------------------------------------------------------------------
        */

        return DB::transaction(function () use (
            $device,
            $data,
            $type
        ) {

            $camera = Camera::query()
                ->where('device_id', $device->id)
                ->where('channel', $data['channel'])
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

                return $this->ignored(
                    'camera_not_found',
                    [
                        'device_id' => $device->id,
                        'channel' => $data['channel'],
                    ]
                );
            }

            $occurredAt = $this->resolveEventDate(
                $data['real_utc']
            );

            /*
            |--------------------------------------------------------------------------
            | Procesar acción
            |--------------------------------------------------------------------------
            */

            return match ($data['action']) {

                'start' => $this->processStart(
                    $device,
                    $camera,
                    $type,
                    $data,
                    $occurredAt
                ),

                'stop' => $this->processStop(
                    $device,
                    $camera,
                    $type,
                    $data,
                    $occurredAt
                ),
            };
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Iniciar evento
    |--------------------------------------------------------------------------
    */

    protected function processStart(
        Device $device,
        Camera $camera,
        string $type,
        array $data,
        Carbon $occurredAt
    ): array {

        /*
        |--------------------------------------------------------------------------
        | Evitar eventos activos duplicados
        |--------------------------------------------------------------------------
        */

        $existing = $this->findActiveEvent(
            $device,
            $camera,
            $type,
            $data['code']
        );

        if ($existing) {

            return $this->result(
                $existing,
                'duplicate'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar si el tipo de evento está habilitado
        |--------------------------------------------------------------------------
        |
        | Las detecciones deshabilitadas se descartan antes de
        | registrarse en la base de datos.
        |
        | Esta validación es independiente del estado general
        | de protección, los horarios y las acciones configuradas.
        |
        */

        if (! $this->protectionService->isEventEnabled(
            $camera,
            $type
        )) {

            return $this->ignored(
                'event_type_disabled',
                [
                    'device_id' => $device->id,
                    'camera_id' => $camera->id,
                    'channel' => $data['channel'],
                    'event_type' => $type,
                    'code' => $data['code'],
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Generar identificador externo
        |--------------------------------------------------------------------------
        */

        $externalId = $this->resolveExternalId(
            $device,
            $camera,
            $data,
            $occurredAt
        );

        /*
        |--------------------------------------------------------------------------
        | Registrar sin iniciar grabación
        |--------------------------------------------------------------------------
        */

        $event = $this->ingestionService->ingest(
            $camera,
            [

                'type' => $type,

                'source' => 'dahua',

                'external_event_id' => $externalId,

                'description' =>
                'Evento recibido desde Dahua mediante HTTP.',

                'started_at' =>
                $occurredAt->toIso8601String(),

                'ended_at' => null,

                'payload' => [

                    ...$data,

                    'provider' => 'dahua',

                    'transport' => 'http_webhook',

                ],
            ],

            dispatchProcessing: false
        );

        return $this->result(
            $event,
            $event->wasRecentlyCreated
                ? 'created'
                : 'duplicate'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Finalizar evento
    |--------------------------------------------------------------------------
    */

    protected function processStop(
        Device $device,
        Camera $camera,
        string $type,
        array $data,
        Carbon $occurredAt
    ): array {

        $event = $this->findActiveEvent(
            $device,
            $camera,
            $type,
            $data['code']
        );

        if (! $event) {

            return $this->ignored(
                'active_event_not_found',
                [
                    'device_id' => $device->id,
                    'camera_id' => $camera->id,
                    'channel' => $data['channel'],
                    'code' => $data['code'],
                ]
            );
        }

        if ($occurredAt->lt($event->started_at)) {

            return $this->ignored(
                'invalid_event_end',
                [
                    'event_id' => $event->id,
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Finalizar y despachar procesamiento central
        |--------------------------------------------------------------------------
        */

        $event = $this->ingestionService->finish(
            $event,
            $occurredAt,
            $data
        );

        return $this->result(
            $event,
            'ended'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Buscar evento activo
    |--------------------------------------------------------------------------
    */

    protected function findActiveEvent(
        Device $device,
        Camera $camera,
        string $type,
        string $code
    ): ?DeviceEvent {

        return DeviceEvent::query()

            ->where('device_id', $device->id)

            ->where('camera_id', $camera->id)

            ->where('source', 'dahua')

            ->where('type', $type)

            ->where('payload->code', $code)

            ->active()

            ->latest('started_at')

            ->lockForUpdate()

            ->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar JSON Dahua
    |--------------------------------------------------------------------------
    */

    protected function normalizePayload(
        array $payload
    ): array {

        $code = $payload['Code'] ?? null;

        $action = $payload['Action'] ?? null;

        $index = $payload['Index'] ?? null;

        if (! is_string($code) || trim($code) === '') {

            throw new InvalidArgumentException(
                'El evento Dahua no contiene Code.'
            );
        }

        if (! is_string($action) || trim($action) === '') {

            throw new InvalidArgumentException(
                'El evento Dahua no contiene Action.'
            );
        }

        if (
            filter_var(
                $index,
                FILTER_VALIDATE_INT
            ) === false
            || (int) $index < 0
            || (int) $index > 255
        ) {

            throw new InvalidArgumentException(
                'El evento Dahua contiene un Index inválido.'
            );
        }

        $eventData = $payload['Data'] ?? [];

        if (! is_array($eventData)) {

            $eventData = [];
        }

        return [

            'code' => strtolower(trim($code)),

            'action' => strtolower(trim($action)),

            'channel_index' => (int) $index,

            // Dahua utiliza índices desde cero.
            'channel' => (int) $index + 1,

            'real_utc' => $eventData['RealUTC'] ?? null,

            'data' => $eventData,

            'raw' => $payload,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Normalizar tipo de evento
    |--------------------------------------------------------------------------
    */

    protected function resolveEventType(
        string $code
    ): ?string {

        return match ($code) {

            'videomotion' =>
            DeviceEvent::TYPE_MOTION,

            'smartmotionhuman' =>
            DeviceEvent::TYPE_PERSON,

            'smartmotionvehicle' =>
            DeviceEvent::TYPE_VEHICLE,

            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver fecha del evento
    |--------------------------------------------------------------------------
    */

    protected function resolveEventDate(
        mixed $realUtc
    ): Carbon {

        if (
            is_numeric($realUtc)
            && (int) $realUtc > 0
        ) {

            return Carbon::createFromTimestamp(
                (int) $realUtc,
                'UTC'
            )->setTimezone(
                config('app.timezone', 'UTC')
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Algunos eventos Stop llegan con Data null.
        | Utilizamos la fecha de recepción como alternativa.
        |--------------------------------------------------------------------------
        */

        return now();
    }

    /*
    |--------------------------------------------------------------------------
    | Generar identificador externo
    |--------------------------------------------------------------------------
    */

    protected function resolveExternalId(
        Device $device,
        Camera $camera,
        array $data,
        Carbon $occurredAt
    ): string {

        return 'dahua-' . hash(
            'sha256',
            implode('|', [

                $device->id,

                $camera->id,

                $data['code'],

                $occurredAt->getTimestamp(),

            ])
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Resultado
    |--------------------------------------------------------------------------
    */

    protected function result(
        DeviceEvent $event,
        string $status
    ): array {

        return [

            'success' => true,

            'status' => $status,

            'event_id' => $event->id,

            'device_id' => $event->device_id,

            'camera_id' => $event->camera_id,

            'event_type' => $event->type,

            'event_status' => $event->status,

            'started_at' =>
            $event->started_at?->toIso8601String(),

            'ended_at' =>
            $event->ended_at?->toIso8601String(),

            'duration_seconds' =>
            $event->duration_seconds,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Evento ignorado
    |--------------------------------------------------------------------------
    */

    protected function ignored(
        string $reason,
        array $data = []
    ): array {

        return [

            'success' => true,

            'status' => 'ignored',

            'reason' => $reason,

            ...$data,

        ];
    }
}
