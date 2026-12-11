<?php

namespace App\Livewire\Customer;

use App\Models\Camera;
use App\Models\DeviceEvent;
use App\Models\Site;
use App\Models\User;
use App\Services\Protection\CameraProtectionService;
use App\Services\Protection\SiteProtectionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.customer')]
class Dashboard extends Component
{
    public ?int $siteId = null;

    public ?string $successMessage = null;

    public ?string $errorMessage = null;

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

    /*
    |--------------------------------------------------------------------------
    | Instalación seleccionada
    |--------------------------------------------------------------------------
    */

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

    protected function availableCameras(
        Site $site
    ): Builder {
        return Camera::query()
            ->accessibleBy($this->actor())
            ->forSite($site->id)
            ->active()
            ->whereHas('device', function (Builder $query) {
                $query->where('is_active', true);
            })
            ->with([
                'device.site',
                'protectionSetting',
                'protectionSetting.schedules',
            ])
            ->ordered();
    }

    /*
    |--------------------------------------------------------------------------
    | Permisos de protección
    |--------------------------------------------------------------------------
    */

    protected function canManageProtection(
        Site $site
    ): bool {
        $user = $this->actor();

        if ($site->trashed() || ! $site->is_active) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasRole('customer')
            && $site->isOwnedBy($user);
    }

    protected function resolveManageableSite(): Site
    {
        $site = $this->currentSite();

        abort_unless($site, 404);

        abort_unless(
            $this->canManageProtection($site),
            403,
            'No tenés permisos para modificar la protección.'
        );

        return $site;
    }

    /*
    |--------------------------------------------------------------------------
    | Activar protección general
    |--------------------------------------------------------------------------
    */

    public function enableProtection(): void
    {
        $site = $this->resolveManageableSite();

        $this->clearMessages();

        try {

            app(SiteProtectionService::class)->enable(
                $site,
                $this->actor()->id
            );

            $this->successMessage =
                'Protección general habilitada.';
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo habilitar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Desactivar protección general
    |--------------------------------------------------------------------------
    */

    public function disableProtection(): void
    {
        $site = $this->resolveManageableSite();

        $this->clearMessages();

        try {

            app(SiteProtectionService::class)->disable(
                $site,
                $this->actor()->id
            );

            $this->successMessage =
                'Protección general deshabilitada.';
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo deshabilitar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Pausar protección
    |--------------------------------------------------------------------------
    */

    public function pauseProtection(
        int $minutes = 30
    ): void {
        $site = $this->resolveManageableSite();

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
                'pause' => 'Duración de pausa inválida.',
            ]);
        }

        if (! $site->protection_enabled) {

            $this->errorMessage =
                'La protección está deshabilitada.';

            return;
        }

        try {

            app(SiteProtectionService::class)->pause(
                $site,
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

    public function resumeProtection(): void
    {
        $site = $this->resolveManageableSite();

        $this->clearMessages();

        if (! $site->protection_enabled) {

            $this->errorMessage =
                'La protección está deshabilitada.';

            return;
        }

        try {

            app(SiteProtectionService::class)->resume(
                $site,
                $this->actor()->id
            );

            $this->successMessage =
                'Protección reanudada.';
        } catch (Throwable $exception) {

            report($exception);

            $this->errorMessage =
                'No se pudo reanudar la protección.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Últimos eventos
    |--------------------------------------------------------------------------
    */

    protected function recentEvents(Site $site): Builder
    {
        return DeviceEvent::query()
            ->accessibleBy($this->actor())
            ->whereHas('device', function (
                Builder $query
            ) use ($site) {

                $query->where('site_id', $site->id);
            })
            ->with([
                'camera',
                'device',
            ])
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Estado general de protección
    |--------------------------------------------------------------------------
    */

    protected function protectionStatus(
        Site $site,
        array $statistics
    ): array {

        if (! $site->protection_enabled) {

            return [
                'status' => 'disabled',
                'label' => 'Protección desactivada',
                'description' =>
                'Las cámaras continúan disponibles.',
                'color' => 'zinc',
                'icon' => 'shield-exclamation',
            ];
        }

        if ($site->protection_paused_until?->isFuture()) {

            return [
                'status' => 'paused',
                'label' => 'Protección pausada',
                'description' =>
                'La protección se reanudará automáticamente.',
                'color' => 'amber',
                'icon' => 'clock',
            ];
        }

        if ($statistics['protection_enabled'] === 0) {

            return [
                'status' => 'unconfigured',
                'label' => 'Protección sin configurar',
                'description' =>
                'No hay cámaras con protección habilitada.',
                'color' => 'amber',
                'icon' => 'shield-exclamation',
            ];
        }

        if ($statistics['protected'] === 0) {

            return [
                'status' => 'standby',
                'label' => 'Protección en espera',
                'description' =>
                'No hay cámaras con protección vigente en este momento.',
                'color' => 'amber',
                'icon' => 'clock',
            ];
        }

        if (
            $statistics['protected_online']
            < $statistics['protected']
        ) {

            return [
                'status' => 'warning',
                'label' => 'Protección con advertencias',
                'description' =>
                'Hay cámaras protegidas cuya conexión no está confirmada.',
                'color' => 'amber',
                'icon' => 'shield-exclamation',
            ];
        }

        return [
            'status' => 'enabled',
            'label' => 'Protección habilitada',
            'description' =>
            'Las cámaras protegidas informan estar en línea.',
            'color' => 'green',
            'icon' => 'shield-check',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Mensajes
    |--------------------------------------------------------------------------
    */

    public function clearMessages(): void
    {
        $this->successMessage = null;

        $this->errorMessage = null;

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Renderizar dashboard
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $sites = $this->availableSites()->get();

        $currentSite = $this->siteId
            ? $sites->firstWhere('id', $this->siteId)
            : null;

        $cameras = $currentSite
            ? $this->availableCameras($currentSite)->get()
            : collect();

        $protectionService = app(
            CameraProtectionService::class
        );

        $cameraProtection = [];

        foreach ($cameras as $camera) {

            $cameraProtection[$camera->id] =
                $protectionService->getSummary($camera);
        }

        $protectionCollection = collect(
            $cameraProtection
        );

        /*
        |--------------------------------------------------------------------------
        | Estadísticas
        |--------------------------------------------------------------------------
        */

        $statistics = [

            'total' => $cameras->count(),

            'online' => $cameras
                ->where('status', Camera::STATUS_ONLINE)
                ->count(),

            'offline' => $cameras
                ->where('status', Camera::STATUS_OFFLINE)
                ->count(),

            'errors' => $cameras
                ->where('status', Camera::STATUS_ERROR)
                ->count(),

            'unknown' => $cameras
                ->where('status', Camera::STATUS_UNKNOWN)
                ->count(),

            'protected' => $protectionCollection
                ->where('protected', true)
                ->count(),

            'protection_enabled' => $protectionCollection
                ->where('enabled', true)
                ->count(),

            'protected_online' => $cameras
                ->filter(
                    fn(Camera $camera) =>
                    $camera->isOnline()
                        && ($cameraProtection[$camera->id]['protected'] ?? false)
                )
                ->count(),

            'events_today' => 0,
        ];

        /*
        |--------------------------------------------------------------------------
        | Eventos del día
        |--------------------------------------------------------------------------
        */

        if ($currentSite) {

            $timezone = $currentSite->timezone
                ?: config('app.timezone', 'UTC');

            $startOfDay = now($timezone)
                ->startOfDay();

            $endOfDay = $startOfDay
                ->copy()
                ->addDay();

            $startOfDay->setTimezone(
                config('app.timezone', 'UTC')
            );

            $endOfDay->setTimezone(
                config('app.timezone', 'UTC')
            );

            $statistics['events_today'] =
                $this->recentEvents($currentSite)
                ->where('started_at', '>=', $startOfDay)
                ->where('started_at', '<', $endOfDay)
                ->count();
        }

        /*
        |--------------------------------------------------------------------------
        | Actividad reciente
        |--------------------------------------------------------------------------
        */

        $recentEvents = $currentSite
            ? $this->recentEvents($currentSite)
            ->limit(5)
            ->get()
            : collect();

        /*
        |--------------------------------------------------------------------------
        | Protección general
        |--------------------------------------------------------------------------
        */

        $protection = $currentSite
            ? $this->protectionStatus(
                $currentSite,
                $statistics
            )
            : null;

        /*
        |--------------------------------------------------------------------------
        | Vista
        |--------------------------------------------------------------------------
        */

        return view('livewire.customer.dashboard', [

            'sites' => $sites,

            'currentSite' => $currentSite,

            'cameras' => $cameras,

            'cameraProtection' => $cameraProtection,

            'statistics' => $statistics,

            'recentEvents' => $recentEvents,

            'protection' => $protection,

            'canManageProtection' => $currentSite
                ? $this->canManageProtection($currentSite)
                : false,
        ]);
    }
}
