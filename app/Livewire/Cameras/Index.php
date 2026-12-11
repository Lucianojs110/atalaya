<?php

namespace App\Livewire\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\Site;
use App\Models\User;

use App\Services\Cameras\CameraStreamService;
use App\Services\Protection\CameraProtectionService;
use App\Services\Protection\SiteProtectionService;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

use Throwable;

#[Layout('components.layouts.app')]
class Index extends Component
{
    public ?int $siteId = null;

    public int $gridSize = 4;

    public array $selectedCameras = [];

    public array $qualities = [];

    public ?string $monitorError = null;

    public ?string $successMessage = null;

    /*
    |--------------------------------------------------------------------------
    | Cámaras disponibles para monitoreo
    |--------------------------------------------------------------------------
    */

    protected function availableCameras()
    {
        return Camera::query()
            ->accessibleBy($this->actor())
            ->active()
            ->whereHas('device', function ($query) {
                $query->where('is_active', true)
                    ->whereHas(
                        'site',
                        fn($site) =>
                        $site->where('is_active', true)
                    );
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Cámaras disponibles para configuración
    |--------------------------------------------------------------------------
    */

    protected function configurableCameras()
    {
        return Camera::query()
            ->accessibleBy($this->actor())
            ->whereHas('device', function ($query) {
                $query->whereHas(
                    'site',
                    fn($site) =>
                    $site->where('is_active', true)
                );
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Instalaciones disponibles
    |--------------------------------------------------------------------------
    */

    protected function availableSites()
    {
        return Site::query()
            ->accessibleBy($this->actor())
            ->active()
            ->whereHas('devices.cameras')
            ->orderBy('name');
    }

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

    public function updatedSiteId(): void
    {
        $this->clearMonitor();

        if (
            $this->siteId
            && ! $this->availableSites()
                ->whereKey($this->siteId)
                ->exists()
        ) {
            $this->siteId = null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Distribución del monitor
    |--------------------------------------------------------------------------
    */

    public function setGridSize(int $size): void
    {
        if (! in_array($size, [1, 4, 9, 16], true)) {
            return;
        }

        $this->gridSize = $size;

        $this->selectedCameras = array_slice(
            array_values($this->selectedCameras),
            0,
            $size
        );

        $this->qualities = array_intersect_key(
            $this->qualities,
            array_flip($this->selectedCameras)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver stream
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
        $this->monitorError = null;

        $camera->loadMissing([
            'device.cloudAccount',
            'mainStream',
            'subStream',
        ]);

        $stream = $this->resolveStream(
            $camera,
            $quality
        );

        if (! $stream) {
            $this->monitorError =
                "La cámara {$camera->name} no tiene un stream disponible.";

            return false;
        }

        try {
            $service = app(CameraStreamService::class);

            if (! $service->startLive($stream)) {
                $this->monitorError =
                    "No se pudo iniciar la transmisión de {$camera->name}.";

                return false;
            }

            return true;
        } catch (Throwable $exception) {

            report($exception);

            $this->monitorError =
                "Error al iniciar la transmisión de {$camera->name}.";

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar cámara
    |--------------------------------------------------------------------------
    */

    public function selectCamera(int $cameraId): void
    {
        $this->monitorError = null;

        if (! $this->siteId) {
            return;
        }

        $camera = $this->availableCameras()
            ->forSite($this->siteId)
            ->with([
                'device.cloudAccount',
                'mainStream',
                'subStream',
            ])
            ->findOrFail($cameraId);

        if (in_array($camera->id, $this->selectedCameras)) {
            return;
        }

        for ($slot = 0; $slot < $this->gridSize; $slot++) {

            if (isset($this->selectedCameras[$slot])) {
                continue;
            }

            $quality = $this->gridSize === 1
                ? 'main'
                : 'sub';

            if (! $this->prepareStream($camera, $quality)) {
                return;
            }

            $this->selectedCameras[$slot] = $camera->id;

            $this->qualities[$camera->id] = $quality;

            return;
        }

        $this->monitorError =
            'No hay espacios disponibles en el monitor.';
    }

    /*
    |--------------------------------------------------------------------------
    | Quitar cámara del monitor
    |--------------------------------------------------------------------------
    */

    public function removeCamera(int $slot): void
    {
        $this->monitorError = null;

        if (! isset($this->selectedCameras[$slot])) {
            return;
        }

        $cameraId = $this->selectedCameras[$slot];

        unset($this->selectedCameras[$slot]);
        unset($this->qualities[$cameraId]);
    }

    /*
    |--------------------------------------------------------------------------
    | Cambiar calidad
    |--------------------------------------------------------------------------
    */

    public function toggleQuality(int $cameraId): void
    {
        $this->monitorError = null;

        if (! $this->siteId) {
            return;
        }

        if (! in_array($cameraId, $this->selectedCameras)) {
            return;
        }

        $camera = $this->availableCameras()
            ->forSite($this->siteId)
            ->with([
                'device.cloudAccount',
                'mainStream',
                'subStream',
            ])
            ->findOrFail($cameraId);

        $current = $this->qualities[$cameraId] ?? 'sub';

        $quality = $current === 'main'
            ? 'sub'
            : 'main';

        if (! $this->prepareStream($camera, $quality)) {
            return;
        }

        $this->qualities[$cameraId] = $quality;
    }

    /*
    |--------------------------------------------------------------------------
    | Limpiar monitor
    |--------------------------------------------------------------------------
    */

    public function clearMonitor(): void
    {
        $this->selectedCameras = [];

        $this->qualities = [];

        $this->monitorError = null;

        $this->successMessage = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Abrir modal de configuración de cámara
    |--------------------------------------------------------------------------
    */

    public function openCameraSettings(int $cameraId): void
    {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $this->dispatch(
            'open-camera-settings',
            cameraId: $camera->id
        )->to(Settings::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Actualización desde el modal
    |--------------------------------------------------------------------------
    */

    #[On('camera-settings-updated')]
    public function cameraSettingsUpdated(
        int $cameraId
    ): void {
        if (! $this->siteId) {
            return;
        }

        $camera = $this->configurableCameras()
            ->forSite($this->siteId)
            ->find($cameraId);

        if (
            ! $camera
            || ! $camera->is_active
            || ! $camera->device?->is_active
        ) {
            foreach ($this->selectedCameras as $slot => $id) {

                if ((int) $id === $cameraId) {
                    unset($this->selectedCameras[$slot]);
                }
            }

            unset($this->qualities[$cameraId]);
        }

        // Livewire actualizará los indicadores.
        // No reiniciamos las transmisiones activas.
    }

    /*
    |--------------------------------------------------------------------------
    | Activar protección individual
    |--------------------------------------------------------------------------
    */

    public function enableCameraProtection(
        int $cameraId
    ): void {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $this->clearMessages();

        $service = app(CameraProtectionService::class);

        $settings = $service->getSettings($camera);

        if (! $settings) {
            $this->monitorError =
                'Primero configurá la protección de esta cámara.';

            $this->openCameraSettings($cameraId);

            return;
        }

        if (
            $settings->isScheduled()
            && ! $settings->schedules()
                ->where('is_active', true)
                ->exists()
        ) {
            $this->monitorError =
                'La cámara no tiene horarios de protección activos.';

            return;
        }

        if (! $settings->eventTypes()->enabled()->exists()) {
            $this->monitorError =
                'Configurá al menos un tipo de evento.';

            return;
        }

        $service->enable(
            $camera,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección habilitada: {$camera->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar protección individual
    |--------------------------------------------------------------------------
    */

    public function disableCameraProtection(
        int $cameraId
    ): void {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $this->clearMessages();

        app(CameraProtectionService::class)->disable(
            $camera,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección deshabilitada: {$camera->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Alternar protección individual
    |--------------------------------------------------------------------------
    */

    public function toggleCameraProtection(
        int $cameraId
    ): void {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $settings = app(CameraProtectionService::class)
            ->getSettings($camera);

        if ($settings?->is_enabled) {

            $this->disableCameraProtection($cameraId);

            return;
        }

        $this->enableCameraProtection($cameraId);
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar protección individual
    |--------------------------------------------------------------------------
    */

    public function pauseCameraProtection(
        int $cameraId,
        int $minutes = 30
    ): void {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $this->clearMessages();

        $this->validatePauseMinutes($minutes);

        $service = app(CameraProtectionService::class);

        $settings = $service->getSettings($camera);

        if (! $settings?->is_enabled) {
            $this->monitorError =
                'La protección de esta cámara está deshabilitada.';

            return;
        }

        $service->pause(
            $camera,
            $minutes,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección de {$camera->name} pausada durante {$minutes} minutos.";
    }

    /*
    |--------------------------------------------------------------------------
    | Reanudar protección individual
    |--------------------------------------------------------------------------
    */

    public function resumeCameraProtection(
        int $cameraId
    ): void {
        $camera = $this->resolveConfigurableCamera(
            $cameraId
        );

        $this->clearMessages();

        $service = app(CameraProtectionService::class);

        if (! $service->getSettings($camera)?->is_enabled) {
            $this->monitorError =
                'La protección de esta cámara está deshabilitada.';

            return;
        }

        $service->resume(
            $camera,
            $this->actor()->id
        );

        $this->successMessage =
            "Pausa finalizada: {$camera->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Activar protección general
    |--------------------------------------------------------------------------
    */

    public function enableSiteProtection(): void
    {
        $site = $this->resolveConfigurableSite();

        $this->clearMessages();

        app(SiteProtectionService::class)->enable(
            $site,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección general habilitada: {$site->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar protección general
    |--------------------------------------------------------------------------
    */

    public function disableSiteProtection(): void
    {
        $site = $this->resolveConfigurableSite();

        $this->clearMessages();

        app(SiteProtectionService::class)->disable(
            $site,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección general deshabilitada: {$site->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Alternar protección general
    |--------------------------------------------------------------------------
    */

    public function toggleSiteProtection(): void
    {
        $site = $this->resolveConfigurableSite();

        if ($site->protection_enabled) {

            $this->disableSiteProtection();

            return;
        }

        $this->enableSiteProtection();
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar protección general
    |--------------------------------------------------------------------------
    */

    public function pauseSiteProtection(
        int $minutes = 30
    ): void {
        $site = $this->resolveConfigurableSite();

        $this->clearMessages();

        $this->validatePauseMinutes($minutes);

        if (! $site->protection_enabled) {
            $this->monitorError =
                'La protección general está deshabilitada.';

            return;
        }

        app(SiteProtectionService::class)->pause(
            $site,
            $minutes,
            $this->actor()->id
        );

        $this->successMessage =
            "Protección general pausada durante {$minutes} minutos.";
    }

    /*
    |--------------------------------------------------------------------------
    | Reanudar protección general
    |--------------------------------------------------------------------------
    */

    public function resumeSiteProtection(): void
    {
        $site = $this->resolveConfigurableSite();

        $this->clearMessages();

        if (! $site->protection_enabled) {
            $this->monitorError =
                'La protección general está deshabilitada.';

            return;
        }

        app(SiteProtectionService::class)->resume(
            $site,
            $this->actor()->id
        );

        $this->successMessage =
            "Pausa general finalizada: {$site->name}.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validar duración de pausa
    |--------------------------------------------------------------------------
    */

    protected function validatePauseMinutes(
        int $minutes
    ): void {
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
                'pause' => 'Duración de pausa inválida.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver cámara configurable
    |--------------------------------------------------------------------------
    */

    protected function resolveConfigurableCamera(
        int $cameraId
    ): Camera {
        abort_unless($this->siteId, 404);

        $camera = $this->configurableCameras()
            ->forSite($this->siteId)
            ->with('device.site')
            ->findOrFail($cameraId);

        if (! $this->canManageCamera($camera)) {
            throw new AuthorizationException(
                'No tenés permisos para configurar esta cámara.'
            );
        }

        return $camera;
    }

    /*
    |--------------------------------------------------------------------------
    | Resolver instalación configurable
    |--------------------------------------------------------------------------
    */

    protected function resolveConfigurableSite(): Site
    {
        abort_unless($this->siteId, 404);

        $site = $this->availableSites()
            ->findOrFail($this->siteId);

        if (! $this->canManageSite($site)) {
            throw new AuthorizationException(
                'No tenés permisos para configurar esta instalación.'
            );
        }

        return $site;
    }

    /*
    |--------------------------------------------------------------------------
    | Permisos de configuración
    |--------------------------------------------------------------------------
    */

    protected function canManageCamera(
        Camera $camera
    ): bool {
        if ($camera->trashed()) {
            return false;
        }

        $device = $camera->device;

        if (! $device || $device->trashed()) {
            return false;
        }

        $site = $device->site;

        return $site !== null
            && $this->canManageSite($site);
    }

    protected function canManageSite(
        Site $site
    ): bool {
        if ($site->trashed() || ! $site->is_active) {
            return false;
        }

        $user = $this->actor();

        return $user->isSuperAdmin()
            || $site->isOwnedBy($user);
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

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Mensajes
    |--------------------------------------------------------------------------
    */

    protected function clearMessages(): void
    {
        $this->monitorError = null;

        $this->successMessage = null;

        $this->resetValidation();
    }

    public function dismissMessages(): void
    {
        $this->clearMessages();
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

        /*
        |--------------------------------------------------------------------------
        | Cámaras activas para reproducción
        |--------------------------------------------------------------------------
        */

        $cameras = $currentSite
            ? $this->availableCameras()
            ->forSite($currentSite->id)
            ->with([
                'device.site',
                'mainStream',
                'subStream',
                'protectionSetting',
            ])
            ->ordered()
            ->get()
            : collect();

        /*
        |--------------------------------------------------------------------------
        | Cámaras para el listado lateral
        |--------------------------------------------------------------------------
        */

        $configurableCameras = $currentSite
            ? $this->configurableCameras()
            ->forSite($currentSite->id)
            ->with([
                'device.site',
                'protectionSetting',
            ])
            ->ordered()
            ->get()
            : collect();

        // Las cámaras deshabilitadas solamente se muestran
        // a usuarios que pueden administrarlas.

        $configurableCameras = $configurableCameras
            ->filter(function (Camera $camera) {
                return (
                    $camera->is_active
                    && $camera->device?->is_active
                ) || $this->canManageCamera($camera);
            })
            ->values();

        $devices = $configurableCameras
            ->groupBy('device_id');

        /*
        |--------------------------------------------------------------------------
        | Estado de protección de cámaras
        |--------------------------------------------------------------------------
        */

        $protectionService = app(
            CameraProtectionService::class
        );

        $cameraProtection = [];

        $cameraPermissions = [];

        foreach ($configurableCameras as $camera) {

            $cameraProtection[$camera->id] =
                $protectionService->getSummary($camera);

            $cameraPermissions[$camera->id] =
                $this->canManageCamera($camera);
        }

        /*
        |--------------------------------------------------------------------------
        | Estado de protección general
        |--------------------------------------------------------------------------
        */

        $siteProtection = $currentSite
            ? app(SiteProtectionService::class)
            ->getSummary($currentSite)
            : null;

        /*
        |--------------------------------------------------------------------------
        | Resumen de instalación
        |--------------------------------------------------------------------------
        */

        $statistics = [
            'total' => $configurableCameras->count(),

            'active' => $configurableCameras
                ->where('is_active', true)
                ->count(),

            'disabled' => $configurableCameras
                ->where('is_active', false)
                ->count(),

            'online' => $cameras
                ->where('status', Camera::STATUS_ONLINE)
                ->count(),

            'offline' => $cameras
                ->where('status', Camera::STATUS_OFFLINE)
                ->count(),

            'protected' => collect($cameraProtection)
                ->where('protected', true)
                ->count(),

            'protection_enabled' => collect($cameraProtection)
                ->where('enabled', true)
                ->count(),

            'paused' => collect($cameraProtection)
                ->filter(
                    fn(array $summary) =>
                    in_array(
                        $summary['status'],
                        [
                            CameraProtectionService::STATUS_PAUSED,
                            CameraProtectionService::STATUS_SITE_PROTECTION_PAUSED,
                        ],
                        true
                    )
                )
                ->count(),
        ];

        /*
        |--------------------------------------------------------------------------
        | Vista
        |--------------------------------------------------------------------------
        */

        return view('livewire.cameras.index', [

            'sites' => $sites,

            'currentSite' => $currentSite,

            'cameras' => $cameras->keyBy('id'),

            'configurableCameras' =>
            $configurableCameras->keyBy('id'),

            'devices' => $devices,

            'cameraProtection' => $cameraProtection,

            'cameraPermissions' => $cameraPermissions,

            'siteProtection' => $siteProtection,

            'canManageCurrentSite' => $currentSite
                ? $this->canManageSite($currentSite)
                : false,

            'statistics' => $statistics,
        ]);
    }
}
