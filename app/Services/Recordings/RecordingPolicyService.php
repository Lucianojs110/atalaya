<?php

namespace App\Services\Recordings;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\RecordingPolicy;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\Protection\CameraProtectionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

class RecordingPolicyService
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
    | Obtener política de grabación
    |--------------------------------------------------------------------------
    */

    public function getPolicy(
        Camera $camera,
        User $actor
    ): ?RecordingPolicy {
        $this->authorizeManagement($camera, $actor);

        return $camera->recordingPolicy()->first();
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

        $policy = $camera->recordingPolicy()->first();

        return [
            'id' => $policy?->id,

            'camera_id' => $camera->id,

            'configured' => $policy !== null,

            'camera_stream_id' =>
            $policy?->camera_stream_id
                ?? $camera->recordingStream?->id,

            'storage_location_id' =>
            $policy?->storage_location_id,

            'mode' =>
            $policy?->mode
                ?? RecordingPolicy::MODE_DISABLED,

            'engine' =>
            $policy?->engine
                ?? RecordingPolicy::ENGINE_MEDIAMTX,

            'retention_days' =>
            $policy?->retention_days ?? 7,

            'segment_duration_seconds' =>
            $policy?->segment_duration_seconds ?? 60,

            'container' =>
            $policy?->container
                ?? RecordingPolicy::CONTAINER_FMP4,

            'pre_event_seconds' =>
            $policy?->pre_event_seconds ?? 5,

            'post_event_seconds' =>
            $policy?->post_event_seconds ?? 15,

            'event_types' =>
            $policy?->event_types ?? [],

            'schedule' =>
            $policy?->schedule ?? [],

            'record_audio' =>
            $policy?->record_audio ?? false,

            'is_active' =>
            $policy?->is_active ?? false,

            'settings' =>
            $policy?->settings ?? [],

            'supports_audio' =>
            (bool) $camera->has_audio,

            'available_event_types' =>
            $this->protectionService
                ->getAvailableEventTypes($camera),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar política de grabación
    |--------------------------------------------------------------------------
    */

    public function save(
        Camera $camera,
        array $data,
        User $actor
    ): RecordingPolicy {

        $this->authorizeManagement($camera, $actor);

        return DB::transaction(function () use (
            $camera,
            $data,
            $actor
        ) {

            $current = Camera::query()
                ->whereKey($camera->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeManagement($current, $actor);

            $policy = $current->recordingPolicy()->first();

            $attributes = array_merge(
                [
                    'camera_stream_id' =>
                    $current->recordingStream?->id,

                    'storage_location_id' => null,

                    'mode' =>
                    RecordingPolicy::MODE_DISABLED,

                    'engine' =>
                    RecordingPolicy::ENGINE_MEDIAMTX,

                    'retention_days' => 7,

                    'segment_duration_seconds' => 60,

                    'container' =>
                    RecordingPolicy::CONTAINER_FMP4,

                    'pre_event_seconds' => 5,

                    'post_event_seconds' => 15,

                    'event_types' => [],

                    'schedule' => [],

                    'record_audio' => false,

                    'is_active' => false,

                    'settings' => [],
                ],

                $policy?->only([
                    'camera_stream_id',
                    'storage_location_id',
                    'mode',
                    'engine',
                    'retention_days',
                    'segment_duration_seconds',
                    'container',
                    'pre_event_seconds',
                    'post_event_seconds',
                    'event_types',
                    'schedule',
                    'record_audio',
                    'is_active',
                    'settings',
                ]) ?? [],

                $data
            );

            /*
        |--------------------------------------------------------------------------
        | Resolver motor y formato automáticamente
        |--------------------------------------------------------------------------
        */

            $attributes = $this->resolveRecordingEngine(
                $attributes
            );

            /*
        |--------------------------------------------------------------------------
        | Validar configuración
        |--------------------------------------------------------------------------
        */

            $validated = $this->validateData(
                $current,
                $attributes,
                $actor
            );

            /*
        |--------------------------------------------------------------------------
        | Actualizar política existente
        |--------------------------------------------------------------------------
        */

            if ($policy) {

                $policy->update($validated);

                return $policy->refresh();
            }

            /*
        |--------------------------------------------------------------------------
        | Crear política
        |--------------------------------------------------------------------------
        */

            return $current->recordingPolicy()
                ->create($validated);
        });
    }

    /*
|--------------------------------------------------------------------------
| Resolver motor y formato de grabación
|--------------------------------------------------------------------------
*/

    protected function resolveRecordingEngine(
        array $attributes
    ): array {

        switch ($attributes['mode']) {

            case RecordingPolicy::MODE_EVENT:

                $attributes['engine'] =
                    RecordingPolicy::ENGINE_FFMPEG;

                $attributes['container'] =
                    RecordingPolicy::CONTAINER_MP4;

                break;

            case RecordingPolicy::MODE_CONTINUOUS:

                $attributes['engine'] =
                    RecordingPolicy::ENGINE_MEDIAMTX;

                $attributes['container'] =
                    RecordingPolicy::CONTAINER_FMP4;

                break;

            case RecordingPolicy::MODE_DISABLED:

                $attributes['is_active'] = false;

                break;
        }

        return $attributes;
    }

    /*
    |--------------------------------------------------------------------------
    | Activar política
    |--------------------------------------------------------------------------
    */

    public function enable(
        Camera $camera,
        User $actor
    ): RecordingPolicy {
        $policy = $this->getPolicy($camera, $actor);

        if (! $policy) {
            throw ValidationException::withMessages([
                'recording_policy' =>
                'Primero configurá la política de grabación.',
            ]);
        }

        if ($policy->mode === RecordingPolicy::MODE_DISABLED) {
            throw ValidationException::withMessages([
                'mode' =>
                'Seleccioná una modalidad de grabación.',
            ]);
        }

        return $this->save(
            $camera,
            ['is_active' => true],
            $actor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar política
    |--------------------------------------------------------------------------
    */

    public function disable(
        Camera $camera,
        User $actor
    ): RecordingPolicy {
        $policy = $this->getPolicy($camera, $actor);

        if (! $policy) {
            throw ValidationException::withMessages([
                'recording_policy' =>
                'La cámara no tiene una política configurada.',
            ]);
        }

        return $this->save(
            $camera,
            ['is_active' => false],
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
        array $data,
        User $actor
    ): array {
        $validated = Validator::make($data, [

            'camera_stream_id' => [
                'nullable',
                'integer',
                'exists:camera_streams,id',
            ],

            'storage_location_id' => [
                'required',
                'integer',
                'exists:storage_locations,id',
            ],

            'mode' => [
                'required',
                Rule::in(array_keys($this->getModes())),
            ],

            'engine' => [
                'required',
                Rule::in(array_keys($this->getEngines())),
            ],

            'retention_days' => [
                'required',
                'integer',
                'min:1',
                'max:3650',
            ],

            'segment_duration_seconds' => [
                'required',
                'integer',
                'min:1',
                'max:3600',
            ],

            'container' => [
                'required',
                Rule::in(array_keys($this->getContainers())),
            ],

            'pre_event_seconds' => [
                'required',
                'integer',
                'min:0',
                'max:300',
            ],

            'post_event_seconds' => [
                'required',
                'integer',
                'min:1',
                'max:3600',
            ],

            'event_types' => [
                'nullable',
                'array',
            ],

            'event_types.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(array_keys(
                    $this->protectionService
                        ->getAvailableEventTypes($camera)
                )),
            ],

            'schedule' => [
                'nullable',
                'array',
            ],

            'schedule.*' => [
                'required',
                'array:day_of_week,start_time,end_time',
            ],

            'schedule.*.day_of_week' => [
                'required',
                'integer',
                'between:1,7',
            ],

            'schedule.*.start_time' => [
                'required',
                'date_format:H:i',
            ],

            'schedule.*.end_time' => [
                'required',
                'date_format:H:i',
            ],

            'record_audio' => [
                'required',
                'boolean',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'settings' => [
                'nullable',
                'array',
            ],

        ])->validate();

        $validated['event_types'] ??= [];
        $validated['schedule'] ??= [];
        $validated['settings'] ??= [];

        /*
        |--------------------------------------------------------------------------
        | Modalidad deshabilitada
        |--------------------------------------------------------------------------
        */

        if (
            $validated['mode']
            === RecordingPolicy::MODE_DISABLED
        ) {
            $validated['is_active'] = false;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar stream
        |--------------------------------------------------------------------------
        */

        $streamId = $validated['camera_stream_id']
            ?? $camera->recordingStream?->id;

        if ($streamId !== null) {

            $stream = $camera->streams()
                ->whereKey($streamId)
                ->first();

            if (! $stream) {
                throw ValidationException::withMessages([
                    'camera_stream_id' =>
                    'El stream no pertenece a esta cámara.',
                ]);
            }

            if (
                $validated['is_active']
                && ! $stream->is_active
            ) {
                throw ValidationException::withMessages([
                    'camera_stream_id' =>
                    'El stream seleccionado está desactivado.',
                ]);
            }

            $validated['camera_stream_id'] = $stream->id;
        } elseif ($validated['is_active']) {

            throw ValidationException::withMessages([
                'camera_stream_id' =>
                'Seleccioná un stream para la grabación.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar almacenamiento
        |--------------------------------------------------------------------------
        */

        $storage = StorageLocation::query()
            ->find($validated['storage_location_id']);

        if (
            ! $storage
            || ! $this->canUseStorage($storage, $actor)
        ) {
            throw ValidationException::withMessages([
                'storage_location_id' =>
                'El almacenamiento no está disponible.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar audio
        |--------------------------------------------------------------------------
        */

        if (
            $validated['record_audio']
            && ! $camera->has_audio
        ) {
            throw ValidationException::withMessages([
                'record_audio' =>
                'La cámara no dispone de audio.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar grabación por eventos
        |--------------------------------------------------------------------------
        */

        if (
            $validated['is_active']
            && $validated['mode'] === RecordingPolicy::MODE_EVENT
            && empty($validated['event_types'])
        ) {
            throw ValidationException::withMessages([
                'event_types' =>
                'Seleccioná al menos un tipo de evento.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar grabación programada
        |--------------------------------------------------------------------------
        */

        if (
            $validated['is_active']
            && $validated['mode'] === RecordingPolicy::MODE_SCHEDULED
            && empty($validated['schedule'])
        ) {
            throw ValidationException::withMessages([
                'schedule' =>
                'Configurá al menos un horario de grabación.',
            ]);
        }

        foreach ($validated['schedule'] as $index => $schedule) {

            if ($schedule['start_time'] === $schedule['end_time']) {
                throw ValidationException::withMessages([
                    "schedule.{$index}.end_time" =>
                    'La hora de inicio y fin no pueden ser iguales.',
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar formato según motor
        |--------------------------------------------------------------------------
        */

        if (
            $validated['engine']
            === RecordingPolicy::ENGINE_MEDIAMTX
            && ! in_array(
                $validated['container'],
                [
                    RecordingPolicy::CONTAINER_FMP4,
                    RecordingPolicy::CONTAINER_MPEGTS,
                ],
                true
            )
        ) {
            throw ValidationException::withMessages([
                'container' =>
                'El formato seleccionado no es compatible con MediaMTX.',
            ]);
        }

        return $validated;
    }

    /*
    |--------------------------------------------------------------------------
    | Streams disponibles
    |--------------------------------------------------------------------------
    */

    public function getAvailableStreams(
        Camera $camera,
        User $actor
    ): array {
        $this->authorizeManagement($camera, $actor);

        return $camera->streams()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn(CameraStream $stream) => [
                'id' => $stream->id,

                'type' => $stream->type,

                'label' => match ($stream->type) {
                    CameraStream::TYPE_MAIN =>
                    'Principal',

                    CameraStream::TYPE_SUB =>
                    'Secundaria',

                    default =>
                    'Personalizada',
                },

                'is_default_recording' =>
                (bool) $stream->is_default_recording,
            ])
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | Modalidades disponibles
    |--------------------------------------------------------------------------
    */

    public function getModes(): array
    {
        return [
            RecordingPolicy::MODE_DISABLED =>
            'Deshabilitada',

            RecordingPolicy::MODE_CONTINUOUS =>
            'Continua',

            RecordingPolicy::MODE_EVENT =>
            'Por eventos',

            RecordingPolicy::MODE_SCHEDULED =>
            'Programada',

            RecordingPolicy::MODE_MANUAL =>
            'Manual',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Motores disponibles
    |--------------------------------------------------------------------------
    */

    public function getEngines(): array
    {
        return [
            RecordingPolicy::ENGINE_MEDIAMTX =>
            'MediaMTX',

            RecordingPolicy::ENGINE_FFMPEG =>
            'FFmpeg',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Formatos disponibles
    |--------------------------------------------------------------------------
    */

    public function getContainers(): array
    {
        return [
            RecordingPolicy::CONTAINER_FMP4 =>
            'Fragmented MP4',

            RecordingPolicy::CONTAINER_MP4 =>
            'MP4',

            RecordingPolicy::CONTAINER_MPEGTS =>
            'MPEG-TS',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Permisos de almacenamiento
    |--------------------------------------------------------------------------
    */

    protected function canUseStorage(
        StorageLocation $storage,
        User $actor
    ): bool {
        return $storage->is_active;
    }

    public function getAvailableStorageLocations(
        Camera $camera,
        User $actor
    ): array {
        $this->authorizeManagement($camera, $actor);

        return StorageLocation::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn(StorageLocation $storage) => [
                'id' => $storage->id,

                'name' => $storage->name,

                'driver' => $storage->driver,

                'is_default' => $storage->is_default,

                'status' => $storage->status,

                'status_label' => $storage->status_label,
            ])
            ->toArray();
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
