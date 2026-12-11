<?php

namespace App\Livewire\Customer;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\CameraProtectionSetting;
use App\Models\Site;
use App\Models\User;
use App\Services\Cameras\CameraStreamService;
use App\Services\Protection\CameraProtectionService;
use App\Services\Protection\ProtectionScheduleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;
use App\Services\Cameras\CameraActivationService;

#[Layout('components.layouts.customer')]
class Cameras extends Component
{
    public ?int $siteId = null;

    #[Locked]
    public array $playingCameras = [];

    #[Locked]
    public array $qualities = [];

    public ?string $errorMessage = null;

    public ?string $successMessage = null;

    /*
    |--------------------------------------------------------------------------
    | Modal de configuración de protección
    |--------------------------------------------------------------------------
    */

    public bool $showProtectionModal = false;

    #[Locked]
    public ?int $protectionCameraId = null;

    #[Locked]
    public string $protectionCameraName = '';

    public string $protectionMode = 'always';

    public array $protectionDays = [];

    public string $protectionStartTime = '20:00';

    public string $protectionEndTime = '07:00';

    #[Locked]
    public bool $hasAdvancedSchedules = false;

    #[Locked]
    public string $protectionScheduleVersion = '';

    public bool $replaceAdvancedSchedules = false;

    public ?string $protectionModalError = null;


    public bool $protectionAllDay = false;

    public array $specialSchedules = [];

    #[Locked]
    public array $inactiveProtectionSchedules = [];

    #[Locked]
    public ?int $editingProtectionDay = null;

    public bool $specialAllDay = false;

    public string $specialStartTime = '20:00';

    public string $specialEndTime = '07:00';

    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->siteId = $this->availableSites()
            ->value('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Usuario autenticado
    |--------------------------------------------------------------------------
    */

    protected function actor(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        abort_unless(
            $user->hasAnyRole([
                'customer',
                'viewer',
                'super_admin',
            ]),
            403
        );

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Instalaciones disponibles
    |--------------------------------------------------------------------------
    */

    protected function availableSites(): Builder
    {
        return Site::query()
            ->accessibleBy($this->actor())
            ->active()
            ->orderBy('name');
    }

    protected function currentSite(): ?Site
    {
        if (! $this->siteId) {
            return null;
        }

        return $this->availableSites()
            ->find($this->siteId);
    }

    public function updatedSiteId(): void
    {
        $this->playingCameras = [];

        $this->qualities = [];

        $this->closeProtectionModal();

        $this->clearMessages();

        if (! $this->currentSite()) {
            $this->siteId = null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Cámaras disponibles
    |--------------------------------------------------------------------------
    */

    protected function availableCameras(): Builder
    {
        return Camera::query()
            ->accessibleBy($this->actor())
            ->whereHas('device', function (Builder $query) {

                $query->where('is_active', true)
                    ->whereHas(
                        'site',
                        fn(Builder $site) =>
                        $site->where('is_active', true)
                    );
            });
    }
    protected function resolveCamera(
        int $cameraId
    ): Camera {
        $site = $this->currentSite();

        abort_unless($site, 404);

        return $this->availableCameras()
            ->forSite($site->id)
            ->with([
                'device.site',
                'device.cloudAccount',
                'mainStream',
                'subStream',
                'protectionSetting',
            ])
            ->findOrFail($cameraId);
    }

    /*
    |--------------------------------------------------------------------------
    | Permisos de protección
    |--------------------------------------------------------------------------
    */

    protected function canManageCamera(
        Camera $camera
    ): bool {
        $user = $this->actor();

        $site = $camera->device?->site;

        if (
            ! $site
            || $site->trashed()
            || ! $site->is_active
        ) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasRole('customer')
            && $site->isOwnedBy($user);
    }

    protected function resolveManageableCamera(
        int $cameraId
    ): Camera {
        $camera = $this->resolveCamera($cameraId);

        abort_unless(
            $this->canManageCamera($camera),
            403
        );

        return $camera;
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver transmisión
    |--------------------------------------------------------------------------
    */

    protected function resolveStream(
        Camera $camera,
        string $quality
    ): ?CameraStream {

        if (! $camera->is_active || $camera->trashed()) {
            return null;
        }

        if ($quality === 'main') {

            return $camera->mainStream?->is_active
                ? $camera->mainStream
                : null;
        }

        if ($camera->subStream?->is_active) {
            return $camera->subStream;
        }

        return $camera->mainStream?->is_active
            ? $camera->mainStream
            : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Preparar transmisión
    |--------------------------------------------------------------------------
    */

    protected function prepareStream(
        Camera $camera,
        string $quality
    ): bool {

        $camera->refresh();

        if (! $camera->is_active || $camera->trashed()) {

            $this->stopCamera($camera->id);

            $this->errorMessage =
                'La cámara está desactivada.';

            return false;
        }

        $stream = $this->resolveStream(
            $camera,
            $quality
        );

        if (! $stream) {

            $this->errorMessage =
                "No hay una transmisión disponible para {$camera->name}.";

            return false;
        }

        try {

            $started = app(CameraStreamService::class)
                ->startLive($stream);

            if (! $started) {

                $this->errorMessage =
                    "No se pudo iniciar el video de {$camera->name}.";

                return false;
            }

            return true;
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                "No se pudo conectar con {$camera->name}.";

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Reproducir cámara
    |--------------------------------------------------------------------------
    */

    public function playCamera(int $cameraId): void
    {
        $this->clearMessages();

        $camera = $this->resolveCamera($cameraId);

        if (in_array(
            $cameraId,
            $this->playingCameras,
            true
        )) {
            return;
        }

        $quality = $this->qualities[$cameraId] ?? 'sub';

        if (! $this->prepareStream($camera, $quality)) {
            return;
        }

        $this->playingCameras[] = $cameraId;

        $this->qualities[$cameraId] = $quality;
    }

    /*
    |--------------------------------------------------------------------------
    | Detener visualización
    |--------------------------------------------------------------------------
    */

    public function stopCamera(int $cameraId): void
    {
        $this->playingCameras = array_values(
            array_filter(
                $this->playingCameras,
                fn($id) => (int) $id !== $cameraId
            )
        );
    }

    public function stopAll(): void
    {
        $this->playingCameras = [];
    }

    /*
    |--------------------------------------------------------------------------
    | Alternar reproducción
    |--------------------------------------------------------------------------
    */

    public function toggleCamera(int $cameraId): void
    {
        if (in_array(
            $cameraId,
            $this->playingCameras,
            true
        )) {

            $this->stopCamera($cameraId);

            return;
        }

        $this->playCamera($cameraId);
    }

    /*
    |--------------------------------------------------------------------------
    | Cambiar calidad
    |--------------------------------------------------------------------------
    */

    public function toggleQuality(int $cameraId): void
    {
        $this->clearMessages();

        $camera = $this->resolveCamera($cameraId);

        if (! in_array(
            $cameraId,
            $this->playingCameras,
            true
        )) {
            return;
        }

        $currentQuality =
            $this->qualities[$cameraId] ?? 'sub';

        $newQuality = $currentQuality === 'main'
            ? 'sub'
            : 'main';

        if (! $this->prepareStream(
            $camera,
            $newQuality
        )) {
            return;
        }

        $this->qualities[$cameraId] = $newQuality;
    }

    /*
    |--------------------------------------------------------------------------
    | Reconectar cámara
    |--------------------------------------------------------------------------
    */

    public function reconnectCamera(int $cameraId): void
    {
        $this->clearMessages();

        $camera = $this->resolveCamera($cameraId);

        if (! in_array(
            $cameraId,
            $this->playingCameras,
            true
        )) {

            $this->playCamera($cameraId);

            return;
        }

        $quality = $this->qualities[$cameraId] ?? 'sub';

        if (! $this->prepareStream(
            $camera,
            $quality
        )) {
            return;
        }

        $this->dispatch(
            'customer-camera-reconnect',
            cameraId: $cameraId
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Abrir modal de protección
    |--------------------------------------------------------------------------
    */

    public function openProtectionModal(
        int $cameraId
    ): void {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->resetProtectionForm();

        $this->clearMessages();

        $this->protectionCameraId = $camera->id;

        $this->protectionCameraName = $camera->name;

        $this->loadProtectionSchedule($camera);

        $this->showProtectionModal = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cargar configuración existente
    |--------------------------------------------------------------------------
    */

    protected function loadProtectionSchedule(
        Camera $camera
    ): void {
        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        $this->protectionScheduleVersion =
            $this->scheduleVersion($settings);

        if (! $settings) {
            $this->protectionMode =
                CameraProtectionSetting::MODE_ALWAYS;

            $this->protectionDays = range(1, 7);

            return;
        }

        $this->protectionMode = $settings->mode;

        $schedules = app(ProtectionScheduleService::class)
            ->getSchedules($settings);

        $this->inactiveProtectionSchedules = $schedules
            ->filter(fn($schedule) => ! $schedule->is_active)
            ->map(fn($schedule) => [
                'day_of_week' => (int) $schedule->day_of_week,
                'start_time' => substr((string) $schedule->start_time, 0, 5),
                'end_time' => substr((string) $schedule->end_time, 0, 5),
                'is_active' => false,
            ])
            ->values()
            ->all();

        $activeSchedules = $schedules
            ->filter(fn($schedule) => $schedule->is_active)
            ->values();

        if ($activeSchedules->isEmpty()) {
            $this->protectionDays = $settings->isAlways()
                ? range(1, 7)
                : [];

            return;
        }

        $this->protectionDays = $activeSchedules
            ->pluck('day_of_week')
            ->map(fn($day) => (int) $day)
            ->unique()
            ->sort()
            ->values()
            ->all();

        /*
    |--------------------------------------------------------------------------
    | Identificar el horario general
    |--------------------------------------------------------------------------
    */

        $groups = $activeSchedules
            ->groupBy(fn($schedule) => implode('|', [
                $schedule->start_time,
                $schedule->end_time,
            ]))
            ->sortByDesc(
                fn($group) => $group
                    ->pluck('day_of_week')
                    ->unique()
                    ->count()
            );

        $generalSchedule = $groups->first()->first();

        $this->protectionAllDay =
            $generalSchedule->isAllDay();

        $this->protectionStartTime = $this->protectionAllDay
            ? '20:00'
            : substr((string) $generalSchedule->start_time, 0, 5);

        $this->protectionEndTime = $this->protectionAllDay
            ? '07:00'
            : substr((string) $generalSchedule->end_time, 0, 5);

        /*
    |--------------------------------------------------------------------------
    | Cargar horarios especiales
    |--------------------------------------------------------------------------
    */

        foreach (
            $activeSchedules->groupBy('day_of_week')
            as $day => $daySchedules
        ) {
            if ($daySchedules->count() > 1) {
                $this->hasAdvancedSchedules = true;
            }

            $schedule = $daySchedules->first();

            $sameAsGeneral =
                $schedule->start_time === $generalSchedule->start_time
                && $schedule->end_time === $generalSchedule->end_time;

            if ($sameAsGeneral) {
                continue;
            }

            $allDay = $schedule->isAllDay();

            $this->specialSchedules[(int) $day] = [
                'all_day' => $allDay,

                'start_time' => $allDay
                    ? '20:00'
                    : substr((string) $schedule->start_time, 0, 5),

                'end_time' => $allDay
                    ? '07:00'
                    : substr((string) $schedule->end_time, 0, 5),
            ];
        }
    }
    /*
    |--------------------------------------------------------------------------
    | Versión de los horarios
    |--------------------------------------------------------------------------
    |
    | Evita sobrescribir cambios realizados desde
    | otro panel mientras el modal está abierto.
    |
    */




    protected function scheduleVersion(
        ?CameraProtectionSetting $settings
    ): string {
        if (! $settings) {
            return 'none';
        }

        $schedules = app(
            ProtectionScheduleService::class
        )->getSchedules($settings)
            ->map(fn($schedule) => [
                'day_of_week' => (int) $schedule->day_of_week,
                'start_time' => (string) $schedule->start_time,
                'end_time' => (string) $schedule->end_time,
                'is_active' => (bool) $schedule->is_active,
            ])
            ->sortBy(fn($schedule) => implode('|', [
                $schedule['day_of_week'],
                $schedule['start_time'],
                $schedule['end_time'],
                (int) $schedule['is_active'],
            ]))
            ->values()
            ->all();

        return hash(
            'sha256',
            json_encode([
                'id' => $settings->id,
                'mode' => $settings->mode,
                'schedules' => $schedules,
            ], JSON_THROW_ON_ERROR)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar día
    |--------------------------------------------------------------------------
    */

    public function toggleProtectionDay(
        int $day
    ): void {
        abort_unless(
            $this->showProtectionModal
                && $this->protectionCameraId,
            404
        );

        $this->resolveManageableCamera(
            $this->protectionCameraId
        );

        if ($day < 1 || $day > 7) {
            return;
        }

        $days = collect($this->protectionDays)
            ->map(fn($value) => (int) $value)
            ->filter(
                fn($value) =>
                $value >= 1 && $value <= 7
            )
            ->unique()
            ->values()
            ->all();

        if (in_array($day, $days, true)) {

            $days = array_values(
                array_filter(
                    $days,
                    fn($value) => $value !== $day
                )
            );
        } else {

            $days[] = $day;
        }

        sort($days);

        $this->protectionDays = $days;

        $this->resetValidation('protectionDays');
    }

    /*
    |--------------------------------------------------------------------------
    | Atajos de selección de días
    |--------------------------------------------------------------------------
    */

    public function selectProtectionDays(
        string $preset
    ): void {
        abort_unless(
            $this->showProtectionModal
                && $this->protectionCameraId,
            404
        );

        $this->resolveManageableCamera(
            $this->protectionCameraId
        );

        $this->protectionDays = match ($preset) {

            'all' => range(1, 7),

            'weekdays' => range(1, 5),

            'weekend' => [6, 7],

            'none' => [],

            default => $this->protectionDays,
        };

        $this->resetValidation('protectionDays');
    }

    /*
    |--------------------------------------------------------------------------
    | Cambiar modalidad de protección
    |--------------------------------------------------------------------------
    */

    public function updatedProtectionMode(): void
    {
        $this->resetValidation();

        $this->protectionModalError = null;
    }

    public function updatedProtectionAllDay(): void
    {
        $this->resetValidation();

        $this->protectionModalError = null;

        if (
            ! $this->protectionAllDay
            && $this->protectionStartTime === '00:00'
            && $this->protectionEndTime === '00:00'
        ) {
            $this->protectionStartTime = '20:00';

            $this->protectionEndTime = '07:00';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración de protección
    |--------------------------------------------------------------------------
    */
    public function saveProtectionSchedule(): void
    {
        $camera = $this->authorizeProtectionForm();

        $this->protectionModalError = null;

        $this->resetValidation();

        $rules = [
            'protectionMode' => [
                'required',
                'in:always,scheduled',
            ],
        ];

        $scheduled = $this->protectionMode
            === CameraProtectionSetting::MODE_SCHEDULED;

        if ($scheduled) {
            $rules = array_merge($rules, [

                'protectionDays' => [
                    'required',
                    'array',
                    'min:1',
                    'max:7',
                ],

                'protectionDays.*' => [
                    'required',
                    'integer',
                    'between:1,7',
                    'distinct',
                ],

                'protectionAllDay' => [
                    'required',
                    'boolean',
                ],

                'specialSchedules' => [
                    'present',
                    'array',
                    'max:7',
                ],

                'specialSchedules.*' => [
                    'required',
                    'array:all_day,start_time,end_time',
                ],

                'specialSchedules.*.all_day' => [
                    'required',
                    'boolean',
                ],

                'specialSchedules.*.start_time' => [
                    'required',
                    'date_format:H:i',
                ],

                'specialSchedules.*.end_time' => [
                    'required',
                    'date_format:H:i',
                ],

                'replaceAdvancedSchedules' => [
                    'required',
                    'boolean',
                ],
            ]);

            if (! $this->protectionAllDay) {
                $rules['protectionStartTime'] = [
                    'required',
                    'date_format:H:i',
                ];

                $rules['protectionEndTime'] = [
                    'required',
                    'date_format:H:i',
                    'different:protectionStartTime',
                ];
            }
        }

        $validated = $this->validate($rules, [
            'protectionDays.required' =>
            'Seleccioná al menos un día.',

            'protectionEndTime.different' =>
            'Las horas deben ser diferentes. Para proteger las 24 horas, seleccioná Todo el día.',
        ]);

        $normalized = [];

        if ($scheduled) {

            /*
        |--------------------------------------------------------------------------
        | Proteger horarios avanzados
        |--------------------------------------------------------------------------
        */

            if (
                $this->hasAdvancedSchedules
                && ! $this->replaceAdvancedSchedules
            ) {
                throw ValidationException::withMessages([
                    'replaceAdvancedSchedules' =>
                    'Existen varias franjas para un mismo día. Confirmá que querés simplificarlas.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | Validar horarios especiales
        |--------------------------------------------------------------------------
        */

            foreach ($validated['specialSchedules'] as $day => $special) {

                if (
                    ! in_array(
                        (string) $day,
                        ['1', '2', '3', '4', '5', '6', '7'],
                        true
                    )
                ) {
                    throw ValidationException::withMessages([
                        'specialSchedules' =>
                        'Existe un día personalizado inválido.',
                    ]);
                }

                if (
                    ! $special['all_day']
                    && $special['start_time'] === $special['end_time']
                ) {
                    throw ValidationException::withMessages([
                        "specialSchedules.{$day}.end_time" =>
                        'Las horas del horario especial deben ser diferentes.',
                    ]);
                }
            }

            /*
        |--------------------------------------------------------------------------
        | Construir horario individual de cada día
        |--------------------------------------------------------------------------
        */

            foreach ($validated['protectionDays'] as $day) {

                $day = (int) $day;

                $special = $validated['specialSchedules'][$day]
                    ?? null;

                $allDay = $special !== null
                    ? (bool) $special['all_day']
                    : (bool) $validated['protectionAllDay'];

                if ($allDay) {
                    $startTime = '00:00';
                    $endTime = '00:00';
                } elseif ($special !== null) {
                    $startTime = $special['start_time'];
                    $endTime = $special['end_time'];
                } else {
                    $startTime = $validated['protectionStartTime'];
                    $endTime = $validated['protectionEndTime'];
                }

                $normalized[] = [
                    'day_of_week' => $day,

                    'start_time' => $startTime,

                    'end_time' => $endTime,

                    'is_active' => true,
                ];
            }

            /*
        |--------------------------------------------------------------------------
        | Conservar horarios inactivos
        |--------------------------------------------------------------------------
        */

            $activeKeys = collect($normalized)
                ->map(fn($schedule) => implode('|', [
                    $schedule['day_of_week'],
                    $schedule['start_time'],
                    $schedule['end_time'],
                ]))
                ->all();

            $inactive = collect(
                $this->inactiveProtectionSchedules
            )
                ->reject(fn($schedule) => in_array(
                    implode('|', [
                        $schedule['day_of_week'],
                        $schedule['start_time'],
                        $schedule['end_time'],
                    ]),
                    $activeKeys,
                    true
                ))
                ->values()
                ->all();

            $normalized = array_merge(
                $normalized,
                $inactive
            );
        }

        try {

            DB::transaction(function () use (
                $camera,
                $validated,
                $scheduled,
                $normalized
            ) {

                $protectionService = app(
                    CameraProtectionService::class
                );

                $scheduleService = app(
                    ProtectionScheduleService::class
                );

                $settings = CameraProtectionSetting::query()
                    ->where('camera_id', $camera->id)
                    ->lockForUpdate()
                    ->first();

                /*
            |--------------------------------------------------------------------------
            | Evitar sobrescribir cambios concurrentes
            |--------------------------------------------------------------------------
            */

                if (
                    $this->scheduleVersion($settings)
                    !== $this->protectionScheduleVersion
                ) {
                    throw ValidationException::withMessages([
                        'protectionMode' =>
                        'La configuración cambió desde otro panel. Cerrá y volvé a abrir el modal.',
                    ]);
                }

                if (! $settings) {
                    $settings = $protectionService
                        ->getOrCreateSettings($camera);
                }

                $settings = CameraProtectionSetting::query()
                    ->whereKey($settings->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
            |--------------------------------------------------------------------------
            | Guardar modalidad
            |--------------------------------------------------------------------------
            */

                $settings->update([
                    'mode' => $validated['protectionMode'],

                    'updated_by' => $this->actor()->id,
                ]);

                /*
            |--------------------------------------------------------------------------
            | Guardar horarios
            |--------------------------------------------------------------------------
            */

                if ($scheduled) {
                    $scheduleService->replaceSchedules(
                        $settings,
                        $normalized
                    );
                }
            });

            $this->closeProtectionModal();

            $this->successMessage =
                "Horarios de protección guardados: {$camera->name}.";

            $this->dispatch(
                'camera-settings-updated',
                cameraId: $camera->id
            );
        } catch (ValidationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            report($exception);

            $this->protectionModalError =
                'No se pudieron guardar los horarios de protección.';
        }
    }
    /*
    |--------------------------------------------------------------------------
    | Cerrar modal
    |--------------------------------------------------------------------------
    */

    public function closeProtectionModal(): void
    {
        $this->showProtectionModal = false;

        $this->resetProtectionForm();
    }

    public function updatedShowProtectionModal(
        bool $value
    ): void {
        if (! $value) {

            $this->resetProtectionForm();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Restablecer formulario del modal
    |--------------------------------------------------------------------------
    */

    protected function resetProtectionForm(): void
    {
        $this->protectionCameraId = null;

        $this->protectionCameraName = '';

        $this->protectionMode =
            CameraProtectionSetting::MODE_ALWAYS;

        $this->protectionDays = [];

        $this->protectionAllDay = false;

        $this->protectionStartTime = '20:00';

        $this->protectionEndTime = '07:00';

        $this->specialSchedules = [];

        $this->inactiveProtectionSchedules = [];

        $this->editingProtectionDay = null;

        $this->specialAllDay = false;

        $this->specialStartTime = '20:00';

        $this->specialEndTime = '07:00';

        $this->hasAdvancedSchedules = false;

        $this->protectionScheduleVersion = '';

        $this->replaceAdvancedSchedules = false;

        $this->protectionModalError = null;

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Activar protección
    |--------------------------------------------------------------------------
    */

    public function enableProtection(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->clearMessages();

        try {

            $service = app(CameraProtectionService::class);

            $settings = $service->getSettings($camera);

            if (! $settings) {

                $this->errorMessage =
                    'La protección todavía no está configurada.';

                return;
            }

            if (
                $settings->isScheduled()
                && ! $settings->schedules()
                    ->where('is_active', true)
                    ->exists()
            ) {

                $this->errorMessage =
                    'La cámara no tiene horarios configurados.';

                return;
            }

            if (! $settings->eventTypes()
                ->enabled()
                ->exists()) {

                $this->errorMessage =
                    'La cámara no tiene detecciones habilitadas.';

                return;
            }

            $service->enable(
                $camera,
                $this->actor()->id
            );

            $this->successMessage =
                "Protección habilitada: {$camera->name}.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo habilitar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar protección
    |--------------------------------------------------------------------------
    */

    public function disableProtection(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->clearMessages();

        try {

            app(CameraProtectionService::class)->disable(
                $camera,
                $this->actor()->id
            );

            $this->successMessage =
                "Protección deshabilitada: {$camera->name}.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo deshabilitar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Alternar protección
    |--------------------------------------------------------------------------
    */

    public function toggleProtection(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        if ($settings?->is_enabled) {

            $this->disableProtection($cameraId);

            return;
        }

        $this->enableProtection($cameraId);
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar protección
    |--------------------------------------------------------------------------
    */

    public function pauseProtection(
        int $cameraId,
        int $minutes = 30
    ): void {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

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

            $this->errorMessage =
                'Duración de pausa inválida.';

            return;
        }

        try {

            $service = app(CameraProtectionService::class);

            if (! $service->getSettings($camera)?->is_enabled) {

                $this->errorMessage =
                    'La protección está deshabilitada.';

                return;
            }

            $service->pause(
                $camera,
                $minutes,
                $this->actor()->id
            );

            $this->successMessage =
                "Protección pausada durante {$minutes} minutos.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo pausar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Reanudar protección
    |--------------------------------------------------------------------------
    */

    public function resumeProtection(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->clearMessages();

        try {

            $service = app(CameraProtectionService::class);

            if (! $service->getSettings($camera)?->is_enabled) {

                $this->errorMessage =
                    'La protección está deshabilitada.';

                return;
            }

            $service->resume(
                $camera,
                $this->actor()->id
            );

            $this->successMessage =
                "Protección reanudada: {$camera->name}.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo reanudar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Mensajes
    |--------------------------------------------------------------------------
    */

    public function clearMessages(): void
    {
        $this->errorMessage = null;

        $this->successMessage = null;
    }

    /*
|--------------------------------------------------------------------------
| Activar cámara
|--------------------------------------------------------------------------
*/

    public function activateCamera(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->clearMessages();

        try {

            $result = app(CameraActivationService::class)
                ->activate($camera);

            if (! ($result['success'] ?? false)) {

                $this->errorMessage =
                    "No se pudo activar completamente {$camera->name}.";

                return;
            }

            $this->successMessage =
                "Cámara activada: {$camera->name}.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                "No se pudo activar {$camera->name}.";
        }
    }

    /*
|--------------------------------------------------------------------------
| Desactivar cámara - Modo privacidad
|--------------------------------------------------------------------------
*/

    public function deactivateCamera(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        $this->clearMessages();

        // Cerrar el reproductor local.

        $this->stopCamera($cameraId);

        unset($this->qualities[$cameraId]);

        // Cerrar el modal de protección si corresponde
        // a la cámara que estamos desactivando.

        if ($this->protectionCameraId === $cameraId) {
            $this->closeProtectionModal();
        }

        try {

            $result = app(CameraActivationService::class)
                ->deactivate($camera);

            if (! ($result['success'] ?? false)) {

                $this->errorMessage =
                    "No se pudo confirmar la privacidad de {$camera->name}. Reintentá la desactivación.";

                return;
            }

            $this->successMessage =
                "Modo privacidad activado: {$camera->name}.";
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                "No se pudo desactivar completamente {$camera->name}.";
        }
    }

    /*
|--------------------------------------------------------------------------
| Alternar privacidad
|--------------------------------------------------------------------------
*/

    public function toggleCameraPrivacy(int $cameraId): void
    {
        $camera = $this->resolveManageableCamera(
            $cameraId
        );

        if ($camera->is_active) {

            $this->deactivateCamera($cameraId);

            return;
        }

        $this->activateCamera($cameraId);
    }
    /*
    |--------------------------------------------------------------------------
    | Renderizar vista
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $sites = $this->availableSites()->get();

        $currentSite = $this->siteId
            ? $sites->firstWhere('id', $this->siteId)
            : null;

        $cameras = $currentSite
            ? $this->availableCameras()
            ->forSite($currentSite->id)
            ->with([
                'device.site',
                'mainStream',
                'subStream',
                'protectionSetting',
                'protectionSetting.schedules',
            ])
            ->ordered()
            ->get()
            : collect();

        $service = app(
            CameraProtectionService::class
        );

        $cameraProtection = [];

        $cameraPermissions = [];

        $cameraStreams = [];

        foreach ($cameras as $camera) {

            $cameraProtection[$camera->id] =
                $service->getSummary($camera);

            $cameraPermissions[$camera->id] =
                $this->canManageCamera($camera);

            $quality = $this->qualities[$camera->id]
                ?? 'sub';

            $cameraStreams[$camera->id] =
                $this->resolveStream(
                    $camera,
                    $quality
                );
        }

        return view('livewire.customer.cameras', [

            'sites' => $sites,

            'currentSite' => $currentSite,

            'cameras' => $cameras,

            'cameraProtection' => $cameraProtection,

            'cameraPermissions' => $cameraPermissions,

            'cameraStreams' => $cameraStreams,

            'days' => app(
                ProtectionScheduleService::class
            )->availableDays(),
        ]);
    }

    /*
|--------------------------------------------------------------------------
| Validar acceso al formulario de protección
|--------------------------------------------------------------------------
*/

    protected function authorizeProtectionForm(): Camera
    {
        abort_unless(
            $this->showProtectionModal
                && $this->protectionCameraId,
            404
        );

        return $this->resolveManageableCamera(
            $this->protectionCameraId
        );
    }

    /*
|--------------------------------------------------------------------------
| Abrir configuración especial de un día
|--------------------------------------------------------------------------
*/

    public function openSpecialSchedule(int $day): void
    {
        $this->authorizeProtectionForm();

        abort_unless($day >= 1 && $day <= 7, 422);

        $this->resetValidation();

        $this->editingProtectionDay = $day;

        $schedule = $this->specialSchedules[$day] ?? null;

        $this->specialAllDay = (bool) (
            $schedule['all_day']
            ?? $this->protectionAllDay
        );

        $this->specialStartTime =
            $schedule['start_time']
            ?? $this->protectionStartTime;

        $this->specialEndTime =
            $schedule['end_time']
            ?? $this->protectionEndTime;
    }

    /*
|--------------------------------------------------------------------------
| Aplicar horario especial
|--------------------------------------------------------------------------
*/

    public function saveSpecialSchedule(): void
    {
        $this->authorizeProtectionForm();

        $day = $this->editingProtectionDay;

        abort_unless(
            $day !== null
                && $day >= 1
                && $day <= 7,
            422
        );

        $rules = [
            'specialAllDay' => 'required|boolean',
        ];

        if (! $this->specialAllDay) {
            $rules['specialStartTime'] =
                'required|date_format:H:i';

            $rules['specialEndTime'] =
                'required|date_format:H:i|different:specialStartTime';
        }

        $this->validate($rules, [
            'specialEndTime.different' =>
            'Las horas de inicio y fin deben ser diferentes.',
        ]);

        $this->specialSchedules[$day] = [
            'all_day' => $this->specialAllDay,

            'start_time' => $this->specialAllDay
                ? '20:00'
                : $this->specialStartTime,

            'end_time' => $this->specialAllDay
                ? '07:00'
                : $this->specialEndTime,
        ];

        // Al personalizar un día, queda seleccionado.

        if (! in_array($day, $this->protectionDays)) {
            $this->protectionDays[] = $day;
        }

        $this->protectionDays = collect(
            $this->protectionDays
        )
            ->map(fn($value) => (int) $value)
            ->unique()
            ->sort()
            ->values()
            ->all();

        ksort($this->specialSchedules);

        $this->closeSpecialSchedule();
    }

    /*
|--------------------------------------------------------------------------
| Eliminar horario especial
|--------------------------------------------------------------------------
*/

    public function removeSpecialSchedule(int $day): void
    {
        $this->authorizeProtectionForm();

        abort_unless($day >= 1 && $day <= 7, 422);

        unset($this->specialSchedules[$day]);

        if ($this->editingProtectionDay === $day) {
            $this->closeSpecialSchedule();
        }
    }

    /*
|--------------------------------------------------------------------------
| Cerrar configuración especial
|--------------------------------------------------------------------------
*/

    public function closeSpecialSchedule(): void
    {
        $this->editingProtectionDay = null;

        $this->specialAllDay = false;

        $this->specialStartTime = '20:00';

        $this->specialEndTime = '07:00';

        $this->resetValidation();
    }
}
