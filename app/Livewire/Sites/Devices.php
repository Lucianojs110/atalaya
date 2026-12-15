<?php

namespace App\Livewire\Sites;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

use App\Livewire\Devices\Concerns\HasDeviceForm;
use App\Livewire\Devices\Concerns\HasDeviceValidation;
use App\Livewire\Devices\Concerns\HasCloudAccounts;
use App\Livewire\Devices\Concerns\HasHikConnect;
use App\Livewire\Devices\Concerns\HasEzviz;
use App\Livewire\Devices\Concerns\HasDahuaP2p;
use App\Livewire\Devices\Concerns\HasAutoRegister;
use App\Livewire\Devices\Concerns\HasDeviceDeletion;
use App\Livewire\Devices\Concerns\HasDeviceWebhook;

class Devices extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    use HasDeviceForm;
    use HasDeviceValidation;
    use HasCloudAccounts;
    use HasHikConnect;
    use HasEzviz;
    use HasDahuaP2p;
    use HasAutoRegister;
    use HasDeviceDeletion;
    use HasDeviceWebhook;

    #[Locked]
    public ?int $siteId = null;

    public string $search = '';

    public string $filterType = '';

    public string $filterStatus = '';

    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(Site $site): void
    {
        $this->authorize('viewAny', [Device::class, $site]);

        $this->siteId = $site->id;
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener instalación
    |--------------------------------------------------------------------------
    */

    protected function getSite(): Site
    {
        abort_if($this->siteId === null, 404);

        $site = Site::findOrFail($this->siteId);

        $this->authorize('viewAny', [Device::class, $site]);

        return $site;
    }

    /*
    |--------------------------------------------------------------------------
    | Filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSearch(): void
    {
        $this->resetPage('devicesPage');
    }

    public function updatedFilterType(): void
    {
        $this->resetPage('devicesPage');
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage('devicesPage');
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar estado
    |--------------------------------------------------------------------------
    */

    public function refreshDeviceStatus(): void
    {
        $this->getSite();
    }

    /*
    |--------------------------------------------------------------------------
    | Renderizar componente
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $site = $this->getSite();

        $query = $site->devices()
            ->with('gateway')
            ->withCount('cameras');

        $search = trim($this->search);

        if ($search !== '') {

            $query->where(function ($query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('host', 'like', "%{$search}%");
            });
        }

        if ($this->filterType !== '') {

            $query->where('type', $this->filterType);
        }

        if ($this->filterStatus !== '') {

            $query->where('status', $this->filterStatus);
        }

        $devices = $query
            ->orderBy('name')
            ->paginate(10, ['*'], 'devicesPage');

        $gateways = collect();

        if (auth()->user()->can('create', [Device::class, $site])) {

            $gateways = Gateway::forSite($site->id)
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                    'is_active',
                ]);
        }

        return view('livewire.sites.devices', [
            'site' => $site,
            'devices' => $devices,
            'gateways' => $gateways,
        ]);
    }
}
