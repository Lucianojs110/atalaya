<?php

namespace App\Services\Events;

use App\Jobs\Events\ProcessDeviceEventJob;
use App\Models\Camera;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Services\Protection\CameraProtectionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DahuaEventService
{
    private const GROUP_GAP_SECONDS = 60;

    private const GROUP_MAX_SECONDS = 300;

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

        $type = $this->resolveEventType($data['code']);

        if (! $type) {
            return $this->ignored(
                'unsupported_event_type',
                ['code' => $data['code']]
            );
        }

        if (! in_array(
            $data['action'],
            ['start', 'stop'],
            true
        )) {
            return $this->ignored(
                'unsupported_event_action',
                ['action' => $data['action']]
            );
        }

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

        $externalId = $this->resolveExternalId(
            $device,
            $camera,
            $data,
            $occurredAt
        );

        $groupingEnabled = $device->isAutoRegisterConfigured();

        /*
        |--------------------------------------------------------------------------
        | Buscar detección duplicada
        |--------------------------------------------------------------------------
        */

        $duplicate = DeviceEvent::query()
            ->where('device_id', $device->id)
            ->where('camera_id', $camera->id)
            ->where('source', 'dahua')
            ->where('external_event_id', $externalId)
            ->first();

        if ($duplicate) {
            return $this->result(
                $duplicate,
                'duplicate'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Buscar grupo pendiente
        |--------------------------------------------------------------------------
        */

        if ($groupingEnabled) {

            $group = $this->findPendingGroup(
                $device,
                $camera,
                $type,
                $data['code']
            );

            if ($group) {

                $metadata = $group->metadata ?? [];

                $grouping = $metadata['grouping'] ?? [];

                $detections = $grouping['detections'] ?? [];

                foreach ($detections as $detection) {

                    if (
                        ($detection['external_event_id'] ?? null)
                        === $externalId
                    ) {
                        return $this->result(
                            $group,
                            'duplicate'
                        );
                    }
                }

                $lastEnd = $group->ended_at;

                $deadline = Carbon::parse(
                    $grouping['deadline_at']
                );

                $maximumEnd = $group->started_at
                    ->copy()
                    ->addSeconds(self::GROUP_MAX_SECONDS);

                if (
                    $lastEnd
                    && now()->lt($deadline)
                    && now()->lt(
                        Carbon::parse($grouping['maximum_deadline_at'])
                    )
                    && $occurredAt->gte($lastEnd)
                    && $occurredAt->lte(
                        $lastEnd->copy()->addSeconds(
                            self::GROUP_GAP_SECONDS
                        )
                    )
                    && $occurredAt->lt($maximumEnd)
                ) {

                    $detections[] = [
                        'external_event_id' => $externalId,
                        'started_at' => $occurredAt->toIso8601String(),
                        'ended_at' => null,
                        'start_payload' => $data,
                        'stop_payload' => null,
                    ];

                    $grouping['detections'] = $detections;

                    $grouping['count'] = count($detections);

                    $grouping['last_started_at'] =
                        $occurredAt->toIso8601String();

                    $grouping['deadline_at'] = null;

                    $grouping['state'] = 'detecting';

                    $metadata['grouping'] = $grouping;

                    $group->update([
                        'status' => DeviceEvent::STATUS_ACTIVE,
                        'ended_at' => null,
                        'metadata' => $metadata,
                    ]);

                    return $this->result(
                        $group->refresh(),
                        'grouped'
                    );
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Crear evento nuevo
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

        if (! $event->wasRecentlyCreated) {
            return $this->result(
                $event,
                'duplicate'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Inicializar agrupación
        |--------------------------------------------------------------------------
        */

        if ($groupingEnabled) {

            $metadata = $event->metadata ?? [];

            $metadata['processing_status'] =
                'waiting_group_end';

            $metadata['grouping'] = [

                'enabled' => true,

                'state' => 'detecting',

                'count' => 1,

                'gap_seconds' => self::GROUP_GAP_SECONDS,

                'max_seconds' => self::GROUP_MAX_SECONDS,

                'last_started_at' =>
                $occurredAt->toIso8601String(),

                'last_ended_at' => null,

                'deadline_at' => null,

                'maximum_deadline_at' => now()
                    ->addSeconds(self::GROUP_MAX_SECONDS)
                    ->toIso8601String(),

                'detections' => [
                    [
                        'external_event_id' => $externalId,
                        'started_at' => $occurredAt->toIso8601String(),
                        'ended_at' => null,
                        'start_payload' => $data,
                        'stop_payload' => null,
                    ],
                ],
            ];

            $event->update([
                'metadata' => $metadata,
            ]);

            /*
            | Programar una comprobación de seguridad
            | para eventos que nunca reciben Stop.
            */

            // Procesar inmediatamente la notificación inicial.
            $this->scheduleProcessing($event, 0);

            // Garantizar el cierre aunque nunca llegue un Stop.
            $this->scheduleProcessing(
                $event,
                self::GROUP_MAX_SECONDS
            );
        }

        return $this->result(
            $event->refresh(),
            'created'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Finalizar detección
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

        $metadata = $event->metadata ?? [];

        $grouping = $metadata['grouping'] ?? [];

        $lastStartedAt = isset(
            $grouping['last_started_at']
        )
            ? Carbon::parse($grouping['last_started_at'])
            : $event->started_at;

        if ($occurredAt->lt($lastStartedAt)) {

            return $this->ignored(
                'invalid_event_end',
                ['event_id' => $event->id]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Evento tradicional sin agrupación
        |--------------------------------------------------------------------------
        */

        if (! ($grouping['enabled'] ?? false)) {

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
        | Finalizar última detección del grupo
        |--------------------------------------------------------------------------
        */
        $maximumEnd = $event->started_at
            ->copy()
            ->addSeconds(self::GROUP_MAX_SECONDS);

        if ($occurredAt->gt($maximumEnd)) {
            $occurredAt = $maximumEnd;
        }
        $detections = $grouping['detections'] ?? [];

        $lastIndex = array_key_last($detections);

        if ($lastIndex !== null) {

            $detections[$lastIndex]['ended_at'] =
                $occurredAt->toIso8601String();

            $detections[$lastIndex]['stop_payload'] =
                $data;
        }

        $grouping['detections'] = $detections;

        $grouping['count'] = count($detections);

        $grouping['state'] = 'waiting';

        $grouping['last_ended_at'] =
            $occurredAt->toIso8601String();

        $grouping['deadline_at'] = now()
            ->addSeconds(self::GROUP_GAP_SECONDS)
            ->toIso8601String();

        $metadata['grouping'] = $grouping;

        $metadata['processing_status'] =
            'waiting_group_end';

        /*
        |--------------------------------------------------------------------------
        | Cerrar detección, pero mantener grupo pendiente
        |--------------------------------------------------------------------------
        */

        $event->update([

            'status' => DeviceEvent::STATUS_ENDED,

            'ended_at' => $occurredAt,

            'metadata' => $metadata,

            'payload' => array_merge(
                $event->payload ?? [],
                ['end_event' => $data]
            ),
        ]);

        /*
        |--------------------------------------------------------------------------
        | Programar procesamiento
        |--------------------------------------------------------------------------
        */

        $this->scheduleProcessing(
            $event,
            self::GROUP_GAP_SECONDS
        );

        return $this->result(
            $event->refresh(),
            'ended'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Buscar grupo pendiente
    |--------------------------------------------------------------------------
    */

    protected function findPendingGroup(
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

            ->where(
                'metadata->processing_status',
                'waiting_group_end'
            )

            ->where(
                'metadata->grouping->state',
                'waiting'
            )

            ->ended()

            ->latest('started_at')

            ->lockForUpdate()

            ->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Programar procesamiento del grupo
    |--------------------------------------------------------------------------
    */

    protected function scheduleProcessing(
        DeviceEvent $event,
        int $seconds
    ): void {

        $eventId = $event->id;

        $scheduledAt = now()->addSeconds($seconds);

        DB::afterCommit(function () use (
            $eventId,
            $scheduledAt
        ) {

            Bus::dispatch(
                (new ProcessDeviceEventJob($eventId))
                    ->delay($scheduledAt)
            );
        });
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

        $grouping = $event->metadata['grouping'] ?? [];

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

            'grouping_enabled' =>
            $grouping['enabled'] ?? false,

            'grouping_state' =>
            $grouping['state'] ?? null,

            'detections_count' =>
            $grouping['count'] ?? 1,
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
