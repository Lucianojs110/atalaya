<?php

namespace App\Services\Recordings;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\DeviceEvent;
use App\Models\RecordingJob;
use App\Models\RecordingPolicy;
use App\Models\StorageLocation;
use App\Services\Protection\ProtectionEventProcessor;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EventRecordingService
{
    public function __construct(
        protected ProtectionEventProcessor $eventProcessor
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Solicitar grabación por evento
    |--------------------------------------------------------------------------
    */

    public function request(
        DeviceEvent $event,
        bool $simulation = false
    ): ?RecordingJob {

        if (! $event->exists) {
            throw new RuntimeException(
                'El evento no está registrado.'
            );
        }

        if ($simulation && $event->source !== 'simulation') {
            throw new RuntimeException(
                'El modo de prueba requiere un evento simulado.'
            );
        }

        return DB::transaction(function () use (
            $event,
            $simulation
        ) {

            $event = DeviceEvent::query()
                ->whereKey($event->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
            |--------------------------------------------------------------------------
            | Validar cámara
            |--------------------------------------------------------------------------
            */

            $camera = Camera::query()
                ->whereKey($event->camera_id)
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
                return null;
            }

            if (
                (int) $camera->device_id
                !== (int) $event->device_id
            ) {
                return null;
            }

            /*
            |--------------------------------------------------------------------------
            | Evitar duplicados del mismo evento
            |--------------------------------------------------------------------------
            */

            $existing = RecordingJob::query()
                ->where('device_event_id', $event->id)
                ->where('type', RecordingJob::TYPE_EVENT)
                ->first();

            if ($existing) {
                return $existing;
            }

            /*
            |--------------------------------------------------------------------------
            | Evaluar protección
            |--------------------------------------------------------------------------
            */

            if (! $simulation) {

                $evaluation = $this->eventProcessor
                    ->evaluate($event);

                if (
                    ! ($evaluation['actions']['recording']['allowed']
                        ?? false)
                ) {
                    return null;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Resolver política de grabación
            |--------------------------------------------------------------------------
            */

            $policy = $this->resolvePolicy(
                $camera,
                $event
            );

            if (! $policy && ! $simulation) {
                return null;
            }

            /*
            |--------------------------------------------------------------------------
            | Identificar estrategia de grabación
            |--------------------------------------------------------------------------
            */

            $payload = $event->payload ?? [];

            $device = $camera->device;

            $ezvizPlayback =
                ! $simulation
                && $event->source === 'ezviz'
                && $device?->brand === 'ezviz'
                && $event->started_at !== null
                && ! empty($payload['account_id'])
                && ! empty($payload['serial']);

            $dahuaPlayback =
                ! $simulation
                && $event->source === 'dahua'
                && $device?->brand === 'dahua'
                && $device->isAutoRegisterConfigured();

            if ($dahuaPlayback) {

                if (
                    $event->status !== DeviceEvent::STATUS_ENDED
                    || ! $event->started_at
                    || ! $event->ended_at
                ) {
                    return null;
                }
            }

            $recordingSource = match (true) {

                $dahuaPlayback => 'dvr_playback',

                $ezvizPlayback => 'sd_playback',

                default => 'live_stream',
            };

            /*
            |--------------------------------------------------------------------------
            | Resolver transmisión
            |--------------------------------------------------------------------------
            |
            | Dahua descarga directamente desde el DVR.
            | Conservamos la referencia al stream, pero no
            | necesitamos una ruta MediaMTX para descargar.
            |
            */

            $stream = $this->resolveStream(
                $camera,
                $policy,
                requireMediaMtx: ! $dahuaPlayback
            );

            if (! $stream) {
                throw new RuntimeException(
                    'No hay un stream disponible para grabar.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Resolver almacenamiento local
            |--------------------------------------------------------------------------
            */

            $storage = $this->resolveLocalStorage();

            /*
            |--------------------------------------------------------------------------
            | Duración y configuración
            |--------------------------------------------------------------------------
            */

            $duration = max(
                1,
                (int) (
                    $policy?->post_event_seconds
                    ?? config(
                        'recordings.event.duration_seconds',
                        30
                    )
                )
            );

            $retention = max(
                1,
                (int) (
                    $policy?->retention_days
                    ?? config(
                        'recordings.event.retention_days',
                        7
                    )
                )
            );

            $recordAudio = (bool) (
                $policy?->record_audio
                ?? config(
                    'recordings.event.record_audio',
                    false
                )
            );

            $preEventSeconds = max(
                0,
                (int) ($policy?->pre_event_seconds ?? 0)
            );

            $postEventSeconds = $duration;

            $playbackStartedAt = null;

            $playbackEndedAt = null;

            $playback = null;

            $scheduledAt = now();

            /*
            |--------------------------------------------------------------------------
            | Grabación histórica EZVIZ
            |--------------------------------------------------------------------------
            */

            if ($ezvizPlayback) {

                $playbackStartedAt = $event->started_at
                    ->copy()
                    ->subSeconds($preEventSeconds);

                $playbackEndedAt = $event->started_at
                    ->copy()
                    ->addSeconds($postEventSeconds);

                $availableAt = $playbackEndedAt
                    ->copy()
                    ->addSeconds(10);

                if ($availableAt->isFuture()) {

                    $scheduledAt = $availableAt;
                }

                $duration =
                    $preEventSeconds + $postEventSeconds;

                $recordAudio = false;

                $playback = [

                    'account_id' =>
                    (int) $payload['account_id'],

                    'serial' =>
                    (string) $payload['serial'],

                    'channel' =>
                    (int) ($payload['channel'] ?? 1),

                    'started_at' => $playbackStartedAt
                        ->copy()
                        ->utc()
                        ->toIso8601String(),

                    'ended_at' => $playbackEndedAt
                        ->copy()
                        ->utc()
                        ->toIso8601String(),

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Grabación histórica Dahua
            |--------------------------------------------------------------------------
            |
            | Descargar desde el disco del DVR:
            |
            | - Segundos previos según la política.
            | - Duración completa del evento.
            | - Segundos posteriores según la política.
            | - Esperar 15 segundos después del intervalo.
            |
            */

            if ($dahuaPlayback) {

                $preEventSeconds = max(
                    0,
                    (int) ($policy?->pre_event_seconds ?? 0)
                );

                $postEventSeconds = max(
                    0,
                    (int) (
                        $policy?->post_event_seconds
                        ?? config(
                            'recordings.event.duration_seconds',
                            30
                        )
                    )
                );

                if ($event->ended_at->lt($event->started_at)) {

                    throw new RuntimeException(
                        'La fecha final del evento Dahua es inválida.'
                    );
                }

                $playbackStartedAt = $event->started_at
                    ->copy()
                    ->subSeconds($preEventSeconds);

                $playbackEndedAt = $event->ended_at
                    ->copy()
                    ->addSeconds($postEventSeconds);

                $duration =
                    $playbackEndedAt->getTimestamp()
                    - $playbackStartedAt->getTimestamp();

                if ($duration <= 0) {

                    throw new RuntimeException(
                        'El intervalo de grabación Dahua no es válido.'
                    );
                }

                if ($duration > 600) {

                    throw new RuntimeException(
                        'La grabación Dahua supera el máximo de 600 segundos.'
                    );
                }

                $availableAt = $playbackEndedAt
                    ->copy()
                    ->addSeconds(15);

                if ($availableAt->isFuture()) {

                    $scheduledAt = $availableAt;
                }

                $playback = [

                    'device_id' => $device->id,

                    'channel' => (int) $camera->channel,

                    'started_at' => $playbackStartedAt
                        ->copy()
                        ->utc()
                        ->toIso8601String(),

                    'ended_at' => $playbackEndedAt
                        ->copy()
                        ->utc()
                        ->toIso8601String(),

                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Reservar acción de grabación
            |--------------------------------------------------------------------------
            */

            if (
                ! $simulation
                && ! $this->eventProcessor->acquireAction(
                    $event,
                    'recording'
                )
            ) {
                return null;
            }

            /*
            |--------------------------------------------------------------------------
            | Crear trabajo de grabación
            |--------------------------------------------------------------------------
            */

            return RecordingJob::create([

                'camera_id' => $camera->id,

                'camera_stream_id' => $stream->id,

                'recording_policy_id' => $policy?->id,

                'storage_location_id' => $storage->id,

                'device_event_id' => $event->id,

                'type' => RecordingJob::TYPE_EVENT,

                'engine' => RecordingJob::ENGINE_FFMPEG,

                'status' => RecordingJob::STATUS_PENDING,

                'scheduled_at' => $scheduledAt,

                'attempts' => 0,

                'max_attempts' => 3,

                'segments_count' => 0,

                'total_bytes' => 0,

                'metadata' => [

                    'duration_seconds' => $duration,

                    'retention_days' => $retention,

                    'record_audio' => $recordAudio,

                    'container' => 'mp4',

                    'event_type' => $event->type,

                    'simulation' => $simulation,

                    'destination_disk' => config(
                        'recordings.storage.destination_disk',
                        'r2'
                    ),

                    'recording_source' => $recordingSource,

                    'pre_event_seconds' => $preEventSeconds,

                    'post_event_seconds' => $postEventSeconds,

                    'playback' => $playback,

                ],

            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver política
    |--------------------------------------------------------------------------
    */

    protected function resolvePolicy(
        Camera $camera,
        DeviceEvent $event
    ): ?RecordingPolicy {

        return RecordingPolicy::query()
            ->forCamera($camera->id)
            ->enabled()
            ->eventBased()
            ->where(
                'engine',
                RecordingPolicy::ENGINE_FFMPEG
            )
            ->orderBy('id')
            ->get()
            ->first(
                fn(RecordingPolicy $policy) =>
                $policy->acceptsEvent($event->type)
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver stream de grabación
    |--------------------------------------------------------------------------
    */

    protected function resolveStream(
        Camera $camera,
        ?RecordingPolicy $policy,
        bool $requireMediaMtx = true
    ): ?CameraStream {

        if ($policy?->camera_stream_id) {

            return $camera->streams()
                ->active()
                ->whereKey($policy->camera_stream_id)
                ->when(
                    $requireMediaMtx,
                    function ($query) {

                        $query
                            ->whereNotNull('mediamtx_path')
                            ->where('mediamtx_path', '!=', '');
                    }
                )
                ->first();
        }

        $stream = $camera->recordingStream
            ?? $camera->mainStream;

        if (
            $stream
            && $stream->is_active
            && (int) $stream->camera_id === (int) $camera->id
            && (
                ! $requireMediaMtx
                || filled($stream->mediamtx_path)
            )
        ) {
            return $stream;
        }

        return $camera->streams()
            ->active()
            ->when(
                $requireMediaMtx,
                function ($query) {

                    $query
                        ->whereNotNull('mediamtx_path')
                        ->where('mediamtx_path', '!=', '');
                }
            )
            ->orderByRaw(
                "CASE WHEN type = 'main' THEN 0 ELSE 1 END"
            )
            ->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver almacenamiento local
    |--------------------------------------------------------------------------
    */

    protected function resolveLocalStorage(): StorageLocation
    {
        $disk = config(
            'recordings.storage.temporary_disk',
            'local'
        );

        $storage = StorageLocation::query()
            ->active()
            ->local()
            ->where('disk', $disk)
            ->orderByDesc('is_default')
            ->first();

        if (! $storage) {
            throw new RuntimeException(
                'No hay un almacenamiento local configurado.'
            );
        }

        return $storage;
    }

    /*
    |--------------------------------------------------------------------------
    | Solicitar grabación de prueba
    |--------------------------------------------------------------------------
    */

    public function simulate(
        DeviceEvent $event
    ): ?RecordingJob {

        return $this->request(
            $event,
            simulation: true
        );
    }
}
