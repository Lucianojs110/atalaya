<?php

namespace App\Livewire\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\Site;
use App\Services\Cameras\CameraStreamService;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Throwable;

#[Layout('components.layouts.app')]
class Index extends Component
{
    public ?int $siteId = null;

    public int $gridSize = 4;

    public array $selectedCameras = [];

    public array $qualities = [];

    public ?string $monitorError = null;

    protected function availableCameras()
    {
        return Camera::query()
            ->accessibleBy(auth()->user())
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

    protected function availableSites()
    {
        $siteIds = $this->availableCameras()
            ->with('device')
            ->get()
            ->pluck('device.site_id')
            ->unique();

        return Site::query()
            ->whereIn('id', $siteIds)
            ->orderBy('name');
    }

    public function mount(): void
    {
        $this->siteId = $this->availableSites()
            ->value('id');
    }

    public function updatedSiteId(): void
    {
        $this->clearMonitor();
    }

    public function setGridSize(int $size): void
    {
        if (!in_array($size, [1, 4, 9, 16], true)) {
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

        if (!$stream) {
            $this->monitorError =
                "La cámara {$camera->name} no tiene un stream disponible.";

            return false;
        }

        try {

            $service = app(CameraStreamService::class);

            if (!$service->startLive($stream)) {
                $this->monitorError =
                    "No se pudo iniciar la transmisión de {$camera->name}.";

                return false;
            }

            return true;
        } catch (Throwable $exception) {

            $this->monitorError =
                "Error al iniciar la transmisión de {$camera->name}.";

            return false;
        }
    }

    public function selectCamera(int $cameraId): void
    {
        $this->monitorError = null;

        if (!$this->siteId) {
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

            if (!$this->prepareStream($camera, $quality)) {
                return;
            }

            $this->selectedCameras[$slot] = $camera->id;

            $this->qualities[$camera->id] = $quality;

            return;
        }

        $this->monitorError =
            'No hay espacios disponibles en el monitor.';
    }

    public function removeCamera(int $slot): void
    {
        $this->monitorError = null;

        if (!isset($this->selectedCameras[$slot])) {
            return;
        }

        $cameraId = $this->selectedCameras[$slot];

        unset($this->selectedCameras[$slot]);
        unset($this->qualities[$cameraId]);
    }

    public function toggleQuality(int $cameraId): void
    {
        $this->monitorError = null;

        if (!$this->siteId) {
            return;
        }

        if (!in_array($cameraId, $this->selectedCameras)) {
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

        if (!$this->prepareStream($camera, $quality)) {
            return;
        }

        $this->qualities[$cameraId] = $quality;
    }

    public function clearMonitor(): void
    {
        $this->selectedCameras = [];

        $this->qualities = [];

        $this->monitorError = null;
    }

    public function render()
    {
        $sites = $this->availableSites()->get();

        $cameras = $this->siteId
            ? $this->availableCameras()
            ->forSite($this->siteId)
            ->with([
                'device.site',
                'mainStream',
                'subStream',
            ])
            ->ordered()
            ->get()
            : collect();

        $devices = $cameras->groupBy('device_id');

        return view('livewire.cameras.index', [
            'sites' => $sites,
            'cameras' => $cameras->keyBy('id'),
            'devices' => $devices,
        ]);
    }
}
