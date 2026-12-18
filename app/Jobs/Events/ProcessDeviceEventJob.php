<?php

namespace App\Jobs\Events;

use App\Jobs\Recordings\RecordEventJob;
use App\Models\DeviceEvent;
use App\Models\RecordingJob;
use App\Services\Cameras\CameraActivationService;
use App\Services\Protection\ProtectionEventProcessor;
use App\Services\Protection\ProtectionNotificationService;
use App\Services\Recordings\EventRecordingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Throwable;

class ProcessDeviceEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $eventId
    ) {
        $this->onConnection(
            config('recordings.queues.connection', 'database')
        );

        $this->onQueue(
            config('recordings.queues.events', 'events')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reintentos
    |--------------------------------------------------------------------------
    */

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    /*
    |--------------------------------------------------------------------------
    | Evitar procesamiento simultáneo
    |--------------------------------------------------------------------------
    */

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'device-event:' . $this->eventId
            ))
                ->releaseAfter(10)
                ->expireAfter(120),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Procesar evento
    |--------------------------------------------------------------------------
    */

    public function handle(
        ProtectionEventProcessor $eventProcessor,
        ProtectionNotificationService $notificationService,
        EventRecordingService $recordingService,
        CameraActivationService $activationService
    ): void {

        $event = DeviceEvent::query()
            ->with([
                'camera.device.site',
            ])
            ->find($this->eventId);

        if (! $event) {
            return;
        }

        if (! $this->prepareEventGroup()) {

            $this->processGroupNotification(
                $eventProcessor,
                $notificationService,
                $activationService
            );

            return;
        }

        $event->refresh();

        $metadata = $event->metadata ?? [];

        /*
        |--------------------------------------------------------------------------
        | Evitar procesar eventos finalizados
        |--------------------------------------------------------------------------
        */

        if (in_array(
            $metadata['processing_status'] ?? null,
            ['completed', 'ignored'],
            true
        )) {
            return;
        }

        $simulation = $event->source === 'simulation'
            || ($metadata['simulated'] ?? false);

        $this->updateMetadata([

            'processing_status' => 'processing',

            'processing_attempts' =>
            (int) ($metadata['processing_attempts'] ?? 0) + 1,

            'processing_started_at' =>
            now()->toIso8601String(),

            'processing_error' => null,

        ]);

        try {

            /*
            |--------------------------------------------------------------------------
            | Validar cámara y privacidad
            |--------------------------------------------------------------------------
            */

            $camera = $event->camera;

            if (
                ! $camera
                || ! $activationService->isOperational($camera)
                || (int) $camera->device_id !== (int) $event->device_id
            ) {

                $this->markIgnored(
                    'camera_not_available'
                );

                return;
            }

            /*
            |--------------------------------------------------------------------------
            | Evaluar protección
            |--------------------------------------------------------------------------
            */

            $evaluation = $eventProcessor
                ->evaluate($event);

            $this->updateMetadata([

                'protection_evaluation' => $evaluation,

                'protection_status' =>
                $evaluation['protection_status'] ?? null,

                'simulation' => $simulation,

            ]);

            /*
            |--------------------------------------------------------------------------
            | Resultados de las acciones
            |--------------------------------------------------------------------------
            */

            $event->refresh();

            $actions = array_replace(
                [
                    'recording' => [
                        'status' => 'ignored',
                        'reason' => null,
                        'recording_job_id' => null,
                    ],

                    'notification' => [
                        'status' => 'ignored',
                        'reason' => null,
                        'count' => 0,
                    ],

                    'siren' => [
                        'status' => 'ignored',
                        'reason' => null,
                    ],
                ],
                $event->metadata['processing_actions'] ?? []
            );

            /*
            |--------------------------------------------------------------------------
            | Procesar grabación
            |--------------------------------------------------------------------------
            |
            | Tanto los eventos reales como los simulados
            | deben respetar la protección y las políticas
            | configuradas por el instalador.
            |
            | No utilizamos simulate() del servicio
            | de grabaciones.
            |
            */

            if (
                $actions['recording']['status']
                !== 'dispatched'
            ) {

                $actions['recording'] =
                    $this->processRecording(
                        $event,
                        $evaluation,
                        $recordingService
                    );

                $this->updateMetadata([
                    'processing_actions' => $actions,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Procesar notificaciones
            |--------------------------------------------------------------------------
            */

            if (
                $actions['notification']['status'] !== 'created'
                && ! ($event->metadata['group_notification_processed'] ?? false)
            ) {

                if ($simulation) {

                    $actions['notification'] = [

                        'status' => 'skipped',

                        'reason' => 'simulation',

                        'count' => 0,

                    ];
                } else {

                    $actions['notification'] =
                        $this->processNotifications(
                            $event,
                            $evaluation,
                            $notificationService
                        );
                }

                $this->updateMetadata([
                    'processing_actions' => $actions,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Procesar sirena
            |--------------------------------------------------------------------------
            |
            | La ejecución física de sirenas todavía
            | no está implementada.
            |
            */

            if ($simulation) {

                $actions['siren'] = [

                    'status' => 'skipped',

                    'reason' => 'simulation',

                ];
            } elseif (
                $evaluation['actions']['siren']['allowed']
                ?? false
            ) {

                $actions['siren'] = [

                    'status' => 'not_implemented',

                    'reason' => 'siren_service_pending',

                ];
            } else {

                $actions['siren'] = [

                    'status' => 'ignored',

                    'reason' =>
                    $evaluation['actions']['siren']['reason']
                        ?? 'disabled',

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Finalizar procesamiento
            |--------------------------------------------------------------------------
            */

            $hasActions = collect($actions)
                ->contains(
                    fn(array $action) => in_array(
                        $action['status'] ?? null,
                        [
                            'dispatched',
                            'created',
                            'already_processed',
                        ],
                        true
                    )
                );

            $status = $hasActions
                ? 'completed'
                : 'ignored';

            $this->updateMetadata([

                'processing_status' => $status,

                'processing_actions' => $actions,

                'processing_reason' => $hasActions
                    ? null
                    : (
                        $evaluation['reason']
                        ?? 'no_actions_executed'
                    ),

                'processed_at' =>
                now()->toIso8601String(),

                'processing_error' => null,

            ]);

            Log::info(
                'Evento Atalaya procesado',
                [
                    'event_id' => $event->id,

                    'camera_id' => $camera->id,

                    'type' => $event->type,

                    'source' => $event->source,

                    'simulation' => $simulation,

                    'status' => $status,

                    'actions' => $actions,
                ]
            );
        } catch (Throwable $exception) {

            $this->updateMetadata([

                'processing_status' => 'retrying',

                'processing_error' =>
                $exception->getMessage(),

                'last_processing_attempt_at' =>
                now()->toIso8601String(),

            ]);

            Log::error(
                'Error procesando evento Atalaya',
                [
                    'event_id' => $this->eventId,

                    'attempt' => $this->attempts(),

                    'error' => $exception->getMessage(),
                ]
            );

            throw $exception;
        }
    }

    /*
|--------------------------------------------------------------------------
| Notificación inicial del grupo
|--------------------------------------------------------------------------
*/

    protected function processGroupNotification(
        ProtectionEventProcessor $eventProcessor,
        ProtectionNotificationService $notificationService,
        CameraActivationService $activationService
    ): void {

        $event = DeviceEvent::query()
            ->with('camera.device.site')
            ->find($this->eventId);

        if (! $event) {
            return;
        }

        $metadata = $event->metadata ?? [];

        $grouping = $metadata['grouping'] ?? [];

        if (! ($grouping['enabled'] ?? false)) {
            return;
        }

        if ($metadata['group_notification_processed'] ?? false) {
            return;
        }

        $camera = $event->camera;

        if (
            ! $camera
            || ! $activationService->isOperational($camera)
            || (int) $camera->device_id !== (int) $event->device_id
        ) {
            return;
        }

        $evaluation = $eventProcessor->evaluate($event);

        $notification = $this->processNotifications(
            $event,
            $evaluation,
            $notificationService
        );

        $event->refresh();

        $actions = $event->metadata['processing_actions'] ?? [];

        $actions['notification'] = $notification;

        $this->updateMetadata([

            'group_notification_processed' => true,

            'group_notification_processed_at' =>
            now()->toIso8601String(),

            'processing_actions' => $actions,
        ]);

        Log::info('Notificación inicial del grupo Dahua procesada', [
            'event_id' => $event->id,
            'camera_id' => $event->camera_id,
            'notification' => $notification,
        ]);
    }
    /*
|--------------------------------------------------------------------------
| Comprobar y finalizar grupo de detecciones
|--------------------------------------------------------------------------
*/

    protected function prepareEventGroup(): bool
    {
        return DB::transaction(function () {

            $event = DeviceEvent::query()
                ->whereKey($this->eventId)
                ->lockForUpdate()
                ->first();

            if (! $event) {
                return false;
            }

            $metadata = $event->metadata ?? [];

            $grouping = $metadata['grouping'] ?? [];

            /*
        | Los eventos tradicionales continúan
        | funcionando exactamente igual.
        */

            if (! ($grouping['enabled'] ?? false)) {
                return true;
            }

            if (($grouping['state'] ?? null) === 'closed') {
                return true;
            }

            $maximumDeadline = Carbon::parse(
                $grouping['maximum_deadline_at']
            );

            $maximumReached = now()->gte(
                $maximumDeadline
            );

            $deadline = ! empty($grouping['deadline_at'])
                ? Carbon::parse($grouping['deadline_at'])
                : null;

            /*
        | Si continúa detectando actividad,
        | esperamos el próximo Stop o el límite máximo.
        */

            if (! $maximumReached) {

                if ($event->isActive()) {
                    return false;
                }

                if (! $deadline || now()->lt($deadline)) {
                    return false;
                }
            }

            /*
        | Cerrar un evento que nunca recibió Stop.
        */

            if ($event->isActive()) {

                $endedAt = $event->started_at
                    ->copy()
                    ->addSeconds(
                        (int) ($grouping['max_seconds'] ?? 300)
                    );

                if ($endedAt->isFuture()) {
                    $endedAt = now();
                }

                if ($endedAt->lt($event->started_at)) {
                    $endedAt = $event->started_at->copy();
                }

                $detections = $grouping['detections'] ?? [];

                $lastIndex = array_key_last($detections);

                if ($lastIndex !== null) {

                    $detections[$lastIndex]['ended_at'] =
                        $endedAt->toIso8601String();

                    $detections[$lastIndex]['forced_end'] = true;
                }

                $grouping['detections'] = $detections;

                $grouping['last_ended_at'] =
                    $endedAt->toIso8601String();

                $event->markEnded($endedAt);
            }

            /*
        | Finalizar definitivamente el grupo.
        */

            $grouping['state'] = 'closed';

            $grouping['closed_at'] =
                now()->toIso8601String();

            $grouping['close_reason'] = $maximumReached
                ? 'maximum_duration'
                : 'inactivity';

            $grouping['deadline_at'] = null;

            $metadata['grouping'] = $grouping;

            $metadata['processing_status'] = 'pending';

            $event->update([
                'metadata' => $metadata,
            ]);

            Log::info('Grupo de eventos Dahua finalizado', [
                'event_id' => $event->id,
                'camera_id' => $event->camera_id,
                'type' => $event->type,
                'detections_count' => $grouping['count'] ?? 1,
                'started_at' => $event->started_at,
                'ended_at' => $event->ended_at,
                'duration_seconds' => $event->duration_seconds,
                'close_reason' => $grouping['close_reason'],
            ]);

            return true;
        });
    }
    /*
    |--------------------------------------------------------------------------
    | Procesar grabación
    |--------------------------------------------------------------------------
    */

    protected function processRecording(
        DeviceEvent $event,
        array $evaluation,
        EventRecordingService $recordingService
    ): array {

        /*
        |--------------------------------------------------------------------------
        | Recuperar una solicitud existente
        |--------------------------------------------------------------------------
        |
        | Permite recuperar un trabajo creado anteriormente
        | cuyo despacho a la cola haya fallado.
        |
        */

        $job = $event->recordingJobs()
            ->where('type', RecordingJob::TYPE_EVENT)
            ->first();

        if (! $job) {

            $configuration =
                $evaluation['actions']['recording'] ?? [];

            if (! ($configuration['allowed'] ?? false)) {

                return [

                    'status' => 'ignored',

                    'reason' =>
                    $configuration['reason']
                        ?? 'recording_not_allowed',

                    'recording_job_id' => null,

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Solicitar grabación respetando políticas
            |--------------------------------------------------------------------------
            */

            $job = $recordingService->request(
                $event
            );

            if (! $job) {

                return [

                    'status' => 'ignored',

                    'reason' =>
                    'recording_policy_not_available_or_disabled',

                    'recording_job_id' => null,

                ];
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar estado del trabajo
        |--------------------------------------------------------------------------
        */

        if (
            $job->status !== RecordingJob::STATUS_PENDING
        ) {

            return [

                'status' => 'already_processed',

                'reason' => null,

                'recording_job_id' => $job->id,

                'recording_job_status' => $job->status,

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Despachar grabación
        |--------------------------------------------------------------------------
        */

        $recordingJob = new RecordEventJob($job->id);

        if (
            $job->scheduled_at
            && $job->scheduled_at->isFuture()
        ) {
            $recordingJob->delay($job->scheduled_at);
        }

        Bus::dispatch($recordingJob);

        Log::info(
            'Grabación solicitada por evento',
            [
                'event_id' => $event->id,

                'camera_id' => $event->camera_id,

                'recording_job_id' => $job->id,
            ]
        );

        return [

            'status' => 'dispatched',

            'reason' => null,

            'recording_job_id' => $job->id,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Procesar notificaciones
    |--------------------------------------------------------------------------
    */

    protected function processNotifications(
        DeviceEvent $event,
        array $evaluation,
        ProtectionNotificationService $notificationService
    ): array {

        /*
        |--------------------------------------------------------------------------
        | Recuperar notificaciones existentes
        |--------------------------------------------------------------------------
        */

        $existingCount = $event->notifications()
            ->count();

        if ($existingCount > 0) {

            return [

                'status' => 'created',

                'reason' => null,

                'count' => $existingCount,

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar autorización
        |--------------------------------------------------------------------------
        */

        $configuration =
            $evaluation['actions']['notification'] ?? [];

        if (! ($configuration['allowed'] ?? false)) {

            return [

                'status' => 'ignored',

                'reason' =>
                $configuration['reason']
                    ?? 'notification_not_allowed',

                'count' => 0,

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Crear notificaciones
        |--------------------------------------------------------------------------
        */

        $notifications = $notificationService
            ->createForEvent(
                $event,
                $event->snapshot_path
            );

        return [

            'status' => $notifications->isNotEmpty()
                ? 'created'
                : 'ignored',

            'reason' => $notifications->isNotEmpty()
                ? null
                : 'no_notifications_created',

            'count' => $notifications->count(),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Marcar evento ignorado
    |--------------------------------------------------------------------------
    */

    protected function markIgnored(
        string $reason
    ): void {

        $this->updateMetadata([

            'processing_status' => 'ignored',

            'processing_reason' => $reason,

            'processed_at' =>
            now()->toIso8601String(),

            'processing_error' => null,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar metadata
    |--------------------------------------------------------------------------
    */

    protected function updateMetadata(
        array $values
    ): void {

        DB::transaction(function () use ($values) {

            $event = DeviceEvent::query()
                ->whereKey($this->eventId)
                ->lockForUpdate()
                ->first();

            if (! $event) {
                return;
            }

            $event->update([

                'metadata' => array_merge(
                    $event->metadata ?? [],
                    $values
                ),

            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Fallo definitivo
    |--------------------------------------------------------------------------
    */

    public function failed(
        ?Throwable $exception
    ): void {

        $event = DeviceEvent::find(
            $this->eventId
        );

        if (! $event) {
            return;
        }

        if (in_array(
            $event->metadata['processing_status'] ?? null,
            ['completed', 'ignored'],
            true
        )) {
            return;
        }

        $error = $exception?->getMessage()
            ?? 'El procesamiento del evento falló.';

        $this->updateMetadata([

            'processing_status' => 'failed',

            'processing_error' => $error,

            'processing_failed_at' =>
            now()->toIso8601String(),

        ]);

        Log::error(
            'Fallo definitivo procesando evento',
            [
                'event_id' => $this->eventId,

                'error' => $error,
            ]
        );
    }
}
