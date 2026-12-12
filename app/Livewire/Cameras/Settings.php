<?php

namespace App\Livewire\Cameras;

use App\Models\Camera;
use App\Models\User;
use App\Models\CameraProtectionSetting;

use App\Services\Cameras\CameraActivationService;
use App\Services\Protection\CameraProtectionService;
use App\Services\Protection\ProtectionScheduleService;
use App\Services\Protection\ProtectionEventTypeService;
use App\Services\Protection\ProtectionRecipientService;
use App\Services\Recordings\RecordingPolicyService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

use Livewire\Component;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;

use Flux\Flux;
use Throwable;

class Settings extends Component
{
    #[Locked]
    public ?int $cameraId = null;

    public string $cameraName = '';

    public string $activeTab = 'general';

    public array $general = [];

    public array $protection = [];

    public array $schedules = [];

    public array $eventTypes = [];

    public array $recipients = [];

    public array $recipientForm = [];

    public ?int $editingRecipientId = null;

    public array $recording = [];

    public array $availableStreams = [];

    public array $availableStorageLocations = [];

    public array $availableUsers = [];

    public array $availableEventTypes = [];

    public array $summary = [];

    public ?string $successMessage = null;

    public ?string $errorMessage = null;

    /*
    |--------------------------------------------------------------------------
    | Abrir modal
    |--------------------------------------------------------------------------
    */

    #[On('open-camera-settings')]
    public function open(int $cameraId): void
    {
        $this->resetValidation();

        $this->reset([
            'cameraId',
            'cameraName',
            'general',
            'protection',
            'schedules',
            'eventTypes',
            'recipients',
            'recipientForm',
            'editingRecipientId',
            'recording',
            'availableStreams',
            'availableStorageLocations',
            'availableUsers',
            'availableEventTypes',
            'summary',
            'successMessage',
            'errorMessage',
        ]);

        $camera = Camera::query()
            ->with('device.site')
            ->findOrFail($cameraId);

        $this->authorizeManagement($camera);

        $this->cameraId = $camera->id;

        $this->cameraName = $camera->name;

        $this->activeTab = 'general';

        $this->loadConfiguration($camera);

        $this->resetRecipientForm();

        Flux::modal('camera-settings')->show();
    }

    /*
    |--------------------------------------------------------------------------
    | Cargar configuración
    |--------------------------------------------------------------------------
    */

    protected function loadConfiguration(
        Camera $camera
    ): void {
        $this->loadGeneral($camera);

        $this->loadProtection($camera);

        $this->loadEventTypes($camera);

        $this->loadRecipients($camera);

        $this->loadRecording($camera);

        $this->loadAvailableUsers($camera);

        $this->refreshSummary($camera);
    }

    protected function loadGeneral(
        Camera $camera
    ): void {
        $this->general = [
            'name' => $camera->name,

            'description' => $camera->description ?? '',

            'location' => $camera->location ?? '',

            'is_active' => (bool) $camera->is_active,

            'has_audio' => (bool) $camera->has_audio,

            'supports_ptz' => (bool) $camera->supports_ptz,

            'supports_motion_detection' =>
            (bool) $camera->supports_motion_detection,

            'supports_person_detection' =>
            (bool) $camera->supports_person_detection,

            'supports_vehicle_detection' =>
            (bool) $camera->supports_vehicle_detection,

            'supports_siren' =>
            (bool) $camera->supports_siren,

            'supports_light' =>
            (bool) $camera->supports_light,
        ];
    }

    protected function loadProtection(
        Camera $camera
    ): void {
        $service = app(CameraProtectionService::class);

        $settings = $service->getSettings($camera);

        $this->protection = [
            'is_enabled' =>
            $settings?->is_enabled ?? false,

            'mode' =>
            $settings?->mode
                ?? CameraProtectionSetting::MODE_ALWAYS,

            'paused_until' =>
            $settings?->paused_until?->toIso8601String(),

            'cooldown_seconds' =>
            $settings?->cooldown_seconds ?? 60,

            'include_snapshot' =>
            $settings?->include_snapshot ?? true,

            'include_clip' =>
            $settings?->include_clip ?? true,

            'auto_siren' =>
            $settings?->auto_siren ?? false,

            'siren_duration_seconds' =>
            $settings?->siren_duration_seconds ?? 30,
        ];

        $this->schedules = $settings
            ? app(ProtectionScheduleService::class)
            ->getSchedules($settings)
            ->map(fn($schedule) => [
                'day_of_week' =>
                (int) $schedule->day_of_week,

                'start_time' =>
                substr((string) $schedule->start_time, 0, 5),

                'end_time' =>
                substr((string) $schedule->end_time, 0, 5),

                'is_active' =>
                (bool) $schedule->is_active,
            ])
            ->values()
            ->toArray()
            : [];
    }

    protected function loadEventTypes(
        Camera $camera
    ): void {
        $service = app(ProtectionEventTypeService::class);

        $this->eventTypes = $service->getConfiguration(
            $camera,
            $this->actor()
        );

        $this->availableEventTypes =
            $service->getAvailableTypes($camera);
    }

    protected function loadRecipients(
        Camera $camera
    ): void {
        $this->recipients =
            app(ProtectionRecipientService::class)
            ->getRecipients(
                $camera,
                $this->actor()
            )
            ->map(fn($recipient) => [
                'id' => $recipient->id,

                'name' => $recipient->name,

                'user_id' => $recipient->user_id,

                'user_name' => $recipient->user?->name,

                'channel' => $recipient->channel,

                'destination' => $recipient->destination,

                'is_active' => (bool) $recipient->is_active,
            ])
            ->values()
            ->toArray();
    }

    protected function loadRecording(
        Camera $camera
    ): void {
        $service = app(RecordingPolicyService::class);

        $actor = $this->actor();

        $this->recording = $service->getConfiguration(
            $camera,
            $actor
        );

        $this->availableStreams =
            $service->getAvailableStreams(
                $camera,
                $actor
            );

        $this->availableStorageLocations =
            $service->getAvailableStorageLocations(
                $camera,
                $actor
            );

        if (
            empty($this->recording['storage_location_id'])
            && ! empty($this->availableStorageLocations)
        ) {
            $this->recording['storage_location_id'] =
                $this->availableStorageLocations[0]['id'];
        }
    }

    protected function loadAvailableUsers(
        Camera $camera
    ): void {
        $site = $camera->device?->site;

        if (! $site) {
            $this->availableUsers = [];

            return;
        }

        $users = $site->users()
            ->wherePivot('is_active', true)
            ->get([
                'users.id',
                'users.name',
            ]);

        if ($site->owner) {
            $users->push($site->owner);
        }

        $this->availableUsers = $users
            ->unique('id')
            ->sortBy('name')
            ->map(fn($user) => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->values()
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | Navegación
    |--------------------------------------------------------------------------
    */

    public function setTab(string $tab): void
    {
        if (! in_array($tab, [
            'general',
            'protection',
            'events',
            'alerts',
            'recording',
            'siren',
        ], true)) {
            return;
        }

        $this->resetValidation();

        $this->clearMessages();

        $this->activeTab = $tab;
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración general
    |--------------------------------------------------------------------------
    */

    public function saveGeneral(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $validated = $this->validate([
            'general.name' =>
            'required|string|max:255',

            'general.description' =>
            'nullable|string|max:5000',

            'general.location' =>
            'nullable|string|max:255',

            'general.has_audio' =>
            'required|boolean',

            'general.supports_ptz' =>
            'required|boolean',

            'general.supports_motion_detection' =>
            'required|boolean',

            'general.supports_person_detection' =>
            'required|boolean',

            'general.supports_vehicle_detection' =>
            'required|boolean',

            'general.supports_siren' =>
            'required|boolean',

            'general.supports_light' =>
            'required|boolean',
        ]);

        DB::transaction(function () use ($camera, $validated) {
            $camera->update($validated['general']);

            $settings = app(CameraProtectionService::class)
                ->getSettings($camera);

            if (! $settings) {
                return;
            }

            if (! $camera->supports_siren) {
                $settings->update([
                    'auto_siren' => false,
                    'updated_by' => $this->actor()->id,
                ]);

                $settings->eventTypes()->update([
                    'trigger_siren' => false,
                ]);
            }

            $unsupportedTypes = [];

            if (! $camera->supports_motion_detection) {
                $unsupportedTypes[] = 'motion';
            }

            if (! $camera->supports_person_detection) {
                $unsupportedTypes[] = 'person';
            }

            if (! $camera->supports_vehicle_detection) {
                $unsupportedTypes[] = 'vehicle';
            }

            if ($unsupportedTypes !== []) {
                $settings->eventTypes()
                    ->whereIn('event_type', $unsupportedTypes)
                    ->update(['is_enabled' => false]);
            }
        });

        $camera->refresh();

        $this->cameraName = $camera->name;

        $this->loadGeneral($camera);

        $this->loadEventTypes($camera);

        $this->protection['auto_siren'] =
            $camera->protectionSetting()
            ->value('auto_siren') ?? false;

        $this->notifyUpdated(
            $camera,
            'Configuración general guardada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Activar y desactivar cámara
    |--------------------------------------------------------------------------
    */

    public function setCameraActive(bool $active): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        if ((bool) $camera->is_active === $active) {
            return;
        }

        try {
            $result = app(CameraActivationService::class)
                ->setActive($camera, $active);

            $camera->refresh();

            $this->general['is_active'] =
                (bool) $camera->is_active;

            $this->refreshSummary($camera);

            $this->dispatch(
                'camera-settings-updated',
                cameraId: $camera->id
            );

            if (! $result['success']) {
                $this->errorMessage = implode(
                    ' ',
                    $result['errors'] ?? []
                );

                return;
            }

            $this->successMessage = $active
                ? 'Cámara habilitada correctamente.'
                : 'Cámara deshabilitada correctamente.';
        } catch (Throwable $exception) {
            report($exception);

            $this->errorMessage =
                'No se pudo modificar el estado de la cámara.';

            $camera->refresh();

            $this->general['is_active'] =
                (bool) $camera->is_active;

            $this->refreshSummary($camera);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar protección y horarios
    |--------------------------------------------------------------------------
    */

    public function saveProtection(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $validated = $this->validate([
            'protection.is_enabled' =>
            'required|boolean',

            'protection.mode' => [
                'required',
                Rule::in([
                    CameraProtectionSetting::MODE_ALWAYS,
                    CameraProtectionSetting::MODE_SCHEDULED,
                ]),
            ],

            'protection.cooldown_seconds' =>
            'required|integer|min:0|max:86400',

            'schedules' =>
            'present|array',

            'schedules.*.day_of_week' =>
            'required|integer|between:1,7',

            'schedules.*.start_time' =>
            'required|date_format:H:i',

            'schedules.*.end_time' =>
            'required|date_format:H:i',

            'schedules.*.is_active' =>
            'required|boolean',
        ]);

        if (
            $validated['protection']['is_enabled']
            && $validated['protection']['mode']
            === CameraProtectionSetting::MODE_SCHEDULED
            && ! collect($validated['schedules'])
                ->contains(fn($schedule) => $schedule['is_active'])
        ) {
            throw ValidationException::withMessages([
                'schedules' =>
                'Configurá al menos un horario activo.',
            ]);
        }

        DB::transaction(function () use (
            $camera,
            $validated
        ) {
            $settings = app(CameraProtectionService::class)
                ->getOrCreateSettings($camera);

            $settings = CameraProtectionSetting::query()
                ->whereKey($settings->id)
                ->lockForUpdate()
                ->firstOrFail();

            $attributes = $validated['protection'];

            if (
                (bool) $settings->is_enabled
                !== (bool) $attributes['is_enabled']
            ) {
                $attributes['paused_until'] = null;
            }

            $settings->update([
                ...$attributes,
                'updated_by' => $this->actor()->id,
            ]);

            app(ProtectionScheduleService::class)
                ->replaceSchedules(
                    $settings,
                    $validated['schedules']
                );
        });

        $this->loadProtection($camera);

        $this->notifyUpdated(
            $camera,
            'Configuración de protección guardada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Administrar horarios
    |--------------------------------------------------------------------------
    */

    public function addSchedule(): void
    {
        $this->resolveCamera();

        $this->schedules[] = [
            'day_of_week' => 1,
            'start_time' => '20:00',
            'end_time' => '07:00',
            'is_active' => true,
        ];
    }

    public function removeSchedule(int $index): void
    {
        $this->resolveCamera();

        unset($this->schedules[$index]);

        $this->schedules = array_values(
            $this->schedules
        );
    }

    public function addWeeklySchedule(): void
    {
        $this->resolveCamera();

        foreach (range(1, 7) as $day) {
            $this->schedules[] = [
                'day_of_week' => $day,
                'start_time' => '20:00',
                'end_time' => '07:00',
                'is_active' => true,
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar y reanudar protección
    |--------------------------------------------------------------------------
    */

    public function pauseProtection(int $minutes): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        if (! in_array($minutes, [
            15,
            30,
            60,
            120,
            240,
            480,
            1440,
        ], true)) {
            throw ValidationException::withMessages([
                'protection.paused_until' =>
                'Duración de pausa inválida.',
            ]);
        }

        $service = app(CameraProtectionService::class);

        $settings = $service->getSettings($camera);

        if (! $settings?->is_enabled) {
            throw ValidationException::withMessages([
                'protection.is_enabled' =>
                'Primero habilitá la protección.',
            ]);
        }

        $settings = $service->pause(
            $camera,
            $minutes,
            $this->actor()->id
        );

        $this->protection['paused_until'] =
            $settings->paused_until?->toIso8601String();

        $this->notifyUpdated(
            $camera,
            "Protección pausada durante {$minutes} minutos."
        );
    }

    public function resumeProtection(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        app(CameraProtectionService::class)->resume(
            $camera,
            $this->actor()->id
        );

        $this->protection['paused_until'] = null;

        $this->notifyUpdated(
            $camera,
            'Pausa de protección finalizada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar tipos de eventos
    |--------------------------------------------------------------------------
    */

    public function saveEvents(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $events = collect($this->eventTypes)
            ->map(function ($event) {
                if (($event['cooldown_seconds'] ?? null) === '') {
                    $event['cooldown_seconds'] = null;
                }

                return $event;
            })
            ->values()
            ->toArray();

        DB::transaction(function () use ($camera, $events) {
            app(ProtectionEventTypeService::class)
                ->saveMany(
                    $camera,
                    $events,
                    $this->actor()
                );

            $policy = $camera->recordingPolicy()->first();

            if ($policy) {
                $types = collect($events)
                    ->filter(
                        fn($event) =>
                        (bool) $event['is_enabled']
                            && (bool) $event['trigger_recording']
                    )
                    ->pluck('event_type')
                    ->unique()
                    ->values()
                    ->all();

                $policy->update([
                    'event_types' => $types,
                ]);
            }
        });

        $this->loadEventTypes($camera);

        $this->loadRecording($camera);

        $this->notifyUpdated(
            $camera,
            'Configuración de eventos guardada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración de alertas
    |--------------------------------------------------------------------------
    */

    public function saveAlerts(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $validated = $this->validate([
            'protection.include_snapshot' =>
            'required|boolean',

            'protection.include_clip' =>
            'required|boolean',
        ]);

        $settings = app(CameraProtectionService::class)
            ->getOrCreateSettings($camera);

        $settings->update([
            ...$validated['protection'],
            'updated_by' => $this->actor()->id,
        ]);

        $this->notifyUpdated(
            $camera,
            'Configuración de alertas guardada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Administrar destinatarios
    |--------------------------------------------------------------------------
    */

    public function resetRecipientForm(): void
    {
        $this->editingRecipientId = null;

        $this->recipientForm = [
            'name' => '',
            'channel' => 'whatsapp',
            'destination' => '',
            'user_id' => null,
            'is_active' => true,
        ];
    }

    public function editRecipient(int $recipientId): void
    {
        $camera = $this->resolveCamera();

        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        abort_unless($settings, 404);

        $recipient = $settings->recipients()
            ->whereKey($recipientId)
            ->firstOrFail();

        $this->editingRecipientId = $recipient->id;

        $this->recipientForm = [
            'name' => $recipient->name ?? '',

            'channel' => $recipient->channel,

            'destination' => $recipient->destination ?? '',

            'user_id' => $recipient->user_id,

            'is_active' => (bool) $recipient->is_active,
        ];
    }

    public function saveRecipient(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $service = app(ProtectionRecipientService::class);

        $data = $this->recipientForm;

        if (($data['user_id'] ?? null) === '') {
            $data['user_id'] = null;
        }

        try {
            if ($this->editingRecipientId) {
                $service->update(
                    $camera,
                    $this->editingRecipientId,
                    $data,
                    $this->actor()
                );
            } else {
                $service->create(
                    $camera,
                    $data,
                    $this->actor()
                );
            }
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $field => $messages) {
                $errors["recipientForm.{$field}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->resetRecipientForm();

        $this->loadRecipients($camera);

        $this->notifyUpdated(
            $camera,
            'Destinatario guardado correctamente.'
        );
    }

    public function toggleRecipient(int $recipientId): void
    {
        $camera = $this->resolveCamera();

        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        abort_unless($settings, 404);

        $recipient = $settings->recipients()
            ->whereKey($recipientId)
            ->firstOrFail();

        $service = app(ProtectionRecipientService::class);

        if ($recipient->is_active) {
            $service->disable(
                $camera,
                $recipientId,
                $this->actor()
            );
        } else {
            $service->enable(
                $camera,
                $recipientId,
                $this->actor()
            );
        }

        $this->loadRecipients($camera);

        $this->notifyUpdated(
            $camera,
            'Estado del destinatario actualizado.'
        );
    }

    public function deleteRecipient(int $recipientId): void
    {
        $camera = $this->resolveCamera();

        app(ProtectionRecipientService::class)->delete(
            $camera,
            $recipientId,
            $this->actor()
        );

        if ($this->editingRecipientId === $recipientId) {
            $this->resetRecipientForm();
        }

        $this->loadRecipients($camera);

        $this->notifyUpdated(
            $camera,
            'Destinatario eliminado.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración de grabación
    |--------------------------------------------------------------------------
    */

    public function saveRecording(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $data = $this->recording;

        foreach (
            [
                'camera_stream_id',
                'storage_location_id',
            ] as $field
        ) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        /*
    |--------------------------------------------------------------------------
    | Activar grabación según modalidad
    |--------------------------------------------------------------------------
    */

        $data['is_active'] = ($data['mode'] ?? 'disabled')
            !== 'disabled';

        /*
    |--------------------------------------------------------------------------
    | Obtener eventos configurados para grabación
    |--------------------------------------------------------------------------
    */

        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        $data['event_types'] = $settings
            ? $settings->eventTypes()
            ->where('is_enabled', true)
            ->where('trigger_recording', true)
            ->pluck('event_type')
            ->toArray()
            : [];

        /*
    |--------------------------------------------------------------------------
    | Guardar política de grabación
    |--------------------------------------------------------------------------
    */

        try {

            app(RecordingPolicyService::class)->save(
                $camera,
                $data,
                $this->actor()
            );
        } catch (ValidationException $exception) {

            $errors = [];

            foreach ($exception->errors() as $field => $messages) {
                $errors["recording.{$field}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $this->loadRecording($camera);

        $this->notifyUpdated(
            $camera,
            'Política de grabación guardada.'
        );
    }

    public function addRecordingSchedule(): void
    {
        $this->resolveCamera();

        $this->recording['schedule'][] = [
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '18:00',
        ];
    }

    public function removeRecordingSchedule(
        int $index
    ): void {
        $this->resolveCamera();

        unset($this->recording['schedule'][$index]);

        $this->recording['schedule'] = array_values(
            $this->recording['schedule']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración de sirena
    |--------------------------------------------------------------------------
    */

    public function saveSiren(): void
    {
        $camera = $this->resolveCamera();

        $this->clearMessages();

        $validated = $this->validate([
            'protection.auto_siren' =>
            'required|boolean',

            'protection.siren_duration_seconds' =>
            'required|integer|min:1|max:120',
        ]);

        if (
            $validated['protection']['auto_siren']
            && ! $camera->supports_siren
        ) {
            throw ValidationException::withMessages([
                'protection.auto_siren' =>
                'La cámara no soporta sirena.',
            ]);
        }

        $settings = app(CameraProtectionService::class)
            ->getOrCreateSettings($camera);

        $settings->update([
            ...$validated['protection'],
            'updated_by' => $this->actor()->id,
        ]);

        $this->notifyUpdated(
            $camera,
            'Configuración de sirena guardada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar estado
    |--------------------------------------------------------------------------
    */

    protected function refreshSummary(
        Camera $camera
    ): void {
        $this->summary =
            app(CameraProtectionService::class)
            ->getSummary($camera->refresh());
    }

    protected function notifyUpdated(
        Camera $camera,
        string $message
    ): void {
        $this->refreshSummary($camera);

        $this->errorMessage = null;

        $this->successMessage = $message;

        $this->dispatch(
            'camera-settings-updated',
            cameraId: $camera->id
        );
    }

    protected function clearMessages(): void
    {
        $this->successMessage = null;

        $this->errorMessage = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Seguridad y permisos
    |--------------------------------------------------------------------------
    */

    protected function actor(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    protected function resolveCamera(): Camera
    {
        abort_unless($this->cameraId, 404);

        $camera = Camera::query()
            ->with('device.site')
            ->findOrFail($this->cameraId);

        $this->authorizeManagement($camera);

        return $camera;
    }

    protected function authorizeManagement(
        Camera $camera
    ): void {
        $user = $this->actor();

        $device = $camera->device;

        $site = $device?->site;

        if (
            $camera->trashed()
            || ! $device
            || $device->trashed()
            || ! $site
            || $site->trashed()
        ) {
            throw new AuthorizationException(
                'La cámara no está disponible.'
            );
        }

        if ($user->isSuperAdmin()) {
            return;
        }

        if (
            $site->is_active
            && $site->isOwnedBy($user)
        ) {
            return;
        }

        throw new AuthorizationException(
            'No tenés permisos para configurar esta cámara.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Vista
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        return view('livewire.cameras.settings', [
            'days' =>
            app(ProtectionScheduleService::class)
                ->availableDays(),

            'channelLabels' =>
            app(ProtectionRecipientService::class)
                ->getChannelLabels(),

            'recordingModes' =>
            app(RecordingPolicyService::class)
                ->getModes(),

            'recordingEngines' =>
            app(RecordingPolicyService::class)
                ->getEngines(),

            'recordingContainers' =>
            app(RecordingPolicyService::class)
                ->getContainers(),
        ]);
    }
}
