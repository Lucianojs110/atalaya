<?php

namespace App\Livewire\Cameras;

use App\Models\Camera;
use App\Models\Site;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('components.layouts.app')]
class Index extends Component
{
    public ?int $siteId = null;

    public int $gridSize = 4;

    public array $selectedCameras = [];

    public array $qualities = [];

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
        $this->selectedCameras = [];
        $this->qualities = [];
    }

    public function setGridSize(int $size): void
    {
        if (!in_array($size, [1, 4, 9, 16], true)) {
            return;
        }

        $this->gridSize = $size;

        $this->selectedCameras = array_slice(
            $this->selectedCameras,
            0,
            $size,
            true
        );
    }

    public function selectCamera(int $cameraId): void
    {
        if (!$this->siteId) {
            return;
        }

        $camera = $this->availableCameras()
            ->forSite($this->siteId)
            ->findOrFail($cameraId);

        if (in_array($camera->id, $this->selectedCameras)) {
            return;
        }

        for ($slot = 0; $slot < $this->gridSize; $slot++) {

            if (!isset($this->selectedCameras[$slot])) {

                $this->selectedCameras[$slot] = $camera->id;

                $this->qualities[$camera->id] =
                    $this->gridSize === 1 ? 'main' : 'sub';

                return;
            }
        }
    }

    public function removeCamera(int $slot): void
    {
        if (!isset($this->selectedCameras[$slot])) {
            return;
        }

        $cameraId = $this->selectedCameras[$slot];

        unset($this->selectedCameras[$slot]);
        unset($this->qualities[$cameraId]);
    }

    public function toggleQuality(int $cameraId): void
    {
        if (!in_array($cameraId, $this->selectedCameras)) {
            return;
        }

        $current = $this->qualities[$cameraId] ?? 'sub';

        $this->qualities[$cameraId] =
            $current === 'main' ? 'sub' : 'main';
    }

    public function clearMonitor(): void
    {
        $this->selectedCameras = [];
        $this->qualities = [];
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
