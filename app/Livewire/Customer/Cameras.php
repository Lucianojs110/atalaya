<?php

namespace App\Livewire\Customer;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\Site;
use App\Models\User;
use App\Services\Cameras\CameraStreamService;
use App\Services\Protection\CameraProtectionService;
use Illuminate\Database\Eloquent\Builder;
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

        // Limitar transmisiones simultáneas
        // desde el panel del cliente.

        if (count($this->playingCameras) >= 4) {

            $this->errorMessage =
                'Podés visualizar hasta 4 cámaras simultáneamente.';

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
        ]);
    }
}
