<?php

namespace App\Livewire\Devices;

use App\Models\Device;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';
    public string $filterSite = '';
    public string $filterType = '';
    public string $filterBrand = '';
    public string $filterStatus = '';

    /*
    |--------------------------------------------------------------------------
    | Consultas
    |--------------------------------------------------------------------------
    */

    protected function availableDevices(): Builder
    {
        return Device::query()
            ->accessibleBy(auth()->user());
    }

    protected function availableSites(): Builder
    {
        $user = auth()->user();

        $query = Site::query()
            ->accessibleBy($user);

        if (! $user->isSuperAdmin()) {
            $query->active();
        }

        return $query;
    }

    /*
    |--------------------------------------------------------------------------
    | Filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterSite(): void
    {
        $this->resetPage();
    }

    public function updatedFilterType(): void
    {
        $this->resetPage();
    }

    public function updatedFilterBrand(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'filterSite',
            'filterType',
            'filterBrand',
            'filterStatus',
        ]);

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas
    |--------------------------------------------------------------------------
    */

    protected function getStatistics(): array
    {
        $query = $this->availableDevices();

        return [
            'total' => (clone $query)->count(),

            'online' => (clone $query)
                ->active()
                ->online()
                ->count(),

            'offline' => (clone $query)
                ->active()
                ->whereIn('status', [
                    Device::STATUS_OFFLINE,
                    Device::STATUS_ERROR,
                ])
                ->count(),

            'unknown' => (clone $query)
                ->active()
                ->where('status', Device::STATUS_UNKNOWN)
                ->count(),

            'inactive' => (clone $query)
                ->where('is_active', false)
                ->count(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $query = $this->availableDevices()
            ->with(['site', 'gateway'])
            ->withCount('cameras');

        $search = trim($this->search);

        if ($search !== '') {

            $query->where(function (Builder $query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('host', 'like', "%{$search}%")
                    ->orWhere('local_ip', 'like', "%{$search}%")
                    ->orWhereHas('site', function (Builder $query) use ($search) {
                        $query->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($this->filterSite !== '') {
            $query->where('site_id', $this->filterSite);
        }

        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }

        if ($this->filterBrand !== '') {
            $query->where('brand', $this->filterBrand);
        }

        if ($this->filterStatus === 'inactive') {

            $query->where('is_active', false);
        } elseif ($this->filterStatus !== '') {

            $query->active()
                ->where('status', $this->filterStatus);
        }

        return view('livewire.devices.index', [

            'devices' => $query
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(15),

            'sites' => $this->availableSites()
                ->orderBy('name')
                ->get(['id', 'name']),

            'statistics' => $this->getStatistics(),

        ]);
    }
}
