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
            ->active()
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
        $service = app(
            CameraProtectionService::class
        );

        $settings = $service->getSettings($camera);

        $this->protectionScheduleVersion =
            $this->scheduleVersion($settings);

        if (! $settings) {

            $this->protectionMode =
                CameraProtectionSetting::MODE_ALWAYS;

            $this->protectionDays = range(1, 7);

            return;
        }

        $this->protectionMode = $settings->mode;

        $schedules = app(
            ProtectionScheduleService::class
        )->getSchedules($settings);

        $activeSchedules = $schedules
            ->filter(
                fn($schedule) => $schedule->is_active
            )
            ->values();

        if ($activeSchedules->isEmpty()) {

            $this->protectionDays = $settings->isAlways()
                ? range(1, 7)
                : [];

            $this->hasAdvancedSchedules =
                $schedules->isNotEmpty();

            return;
        }

        $firstSchedule = $activeSchedules->first();

        $this->protectionStartTime = substr(
            (string) $firstSchedule->start_time,
            0,
            5
        );

        $this->protectionEndTime = substr(
            (string) $firstSchedule->end_time,
            0,
            5
        );

        $this->protectionDays = $activeSchedules
            ->pluck('day_of_week')
            ->map(fn($day) => (int) $day)
            ->unique()
            ->sort()
            ->values()
            ->all();

        /*
        |--------------------------------------------------------------------------
        | Detectar horarios avanzados
        |--------------------------------------------------------------------------
        |
        | El modal simplificado permite una misma
        | franja horaria para varios días.
        |
        | Si el instalador configuró horarios distintos,
        | no deben reemplazarse sin confirmación.
        |
        */

        $differentTimeRanges = $activeSchedules
            ->map(fn($schedule) => implode('|', [
                substr((string) $schedule->start_time, 0, 5),
                substr((string) $schedule->end_time, 0, 5),
            ]))
            ->unique()
            ->count();

        $multipleSchedulesPerDay = $activeSchedules
            ->groupBy('day_of_week')
            ->contains(
                fn($group) => $group->count() > 1
            );

        $hasInactiveSchedules = $schedules
            ->contains(
                fn($schedule) => ! $schedule->is_active
            );

        $this->hasAdvancedSchedules =
            $differentTimeRanges > 1
            || $multipleSchedulesPerDay
            || $hasInactiveSchedules;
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

    /*
    |--------------------------------------------------------------------------
    | Guardar configuración de protección
    |--------------------------------------------------------------------------
    */

    public function saveProtectionSchedule(): void
    {
        abort_unless(
            $this->showProtectionModal
                && $this->protectionCameraId,
            404
        );

        $camera = $this->resolveManageableCamera(
            $this->protectionCameraId
        );

        $this->protectionModalError = null;

        $this->resetValidation();

        $validated = $this->validate([
            'protectionMode' => [
                'required',
                'in:always,scheduled',
            ],

            'protectionDays' => [
                'required_if:protectionMode,scheduled',
                'array',
                'max:7',
            ],

            'protectionDays.*' => [
                'required',
                'integer',
                'between:1,7',
                'distinct',
            ],

            'protectionStartTime' => [
                'required_if:protectionMode,scheduled',
                'date_format:H:i',
            ],

            'protectionEndTime' => [
                'required_if:protectionMode,scheduled',
                'date_format:H:i',
            ],

            'replaceAdvancedSchedules' => [
                'boolean',
            ],
        ], [
            'protectionDays.required_if' =>
            'Seleccioná al menos un día.',

            'protectionDays.*.between' =>
            'El día seleccionado no es válido.',

            'protectionStartTime.required_if' =>
            'Indicá la hora de activación.',

            'protectionEndTime.required_if' =>
            'Indicá la hora de desactivación.',

            'protectionStartTime.date_format' =>
            'La hora de activación no es válida.',

            'protectionEndTime.date_format' =>
            'La hora de desactivación no es válida.',
        ]);

        $scheduled = $validated['protectionMode']
            === CameraProtectionSetting::MODE_SCHEDULED;

        if ($scheduled) {

            if (empty($validated['protectionDays'])) {

                throw ValidationException::withMessages([
                    'protectionDays' =>
                    'Seleccioná al menos un día.',
                ]);
            }

            if (
                $validated['protectionStartTime']
                === $validated['protectionEndTime']
            ) {

                throw ValidationException::withMessages([
                    'protectionEndTime' =>
                    'Las horas de activación y desactivación no pueden ser iguales.',
                ]);
            }

            if (
                $this->hasAdvancedSchedules
                && ! $validated['replaceAdvancedSchedules']
            ) {

                throw ValidationException::withMessages([
                    'replaceAdvancedSchedules' =>
                    'Confirmá que querés reemplazar los horarios avanzados.',
                ]);
            }
        }

        try {

            DB::transaction(function () use (
                $camera,
                $validated,
                $scheduled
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
                | Verificar cambios concurrentes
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
                |
                | No modificamos las detecciones,
                | destinatarios, sirena ni grabaciones.
                |
                | Tampoco alteramos el estado habilitado
                | ni las pausas existentes.
                |
                */

                $settings->update([
                    'mode' => $validated['protectionMode'],

                    'updated_by' => $this->actor()->id,
                ]);

                /*
                |--------------------------------------------------------------------------
                | Guardar días y horarios
                |--------------------------------------------------------------------------
                */

                if ($scheduled) {

                    $days = collect(
                        $validated['protectionDays']
                    )
                        ->map(fn($day) => (int) $day)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    $scheduleService->setWeeklySchedule(
                        $settings,
                        $days,
                        $validated['protectionStartTime'],
                        $validated['protectionEndTime']
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Modalidad permanente
                |--------------------------------------------------------------------------
                |
                | Conservamos los horarios anteriores.
                | Así pueden recuperarse posteriormente.
                |
                */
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

        $this->protectionStartTime = '20:00';

        $this->protectionEndTime = '07:00';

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
}
