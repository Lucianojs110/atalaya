<?php

namespace App\Livewire\Sites;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;
use App\Jobs\P2p\ConnectP2pDeviceJob;
use App\Jobs\P2p\DisconnectP2pDeviceJob;
use App\Jobs\P2p\RestartP2pDeviceJob;
use App\Jobs\P2p\CheckP2pDeviceJob;
use App\Jobs\P2p\ReleaseP2pDeviceJob;
use App\Models\CloudAccount;
use App\Services\P2p\HikConnectImportService;
use Livewire\Attributes\Computed;
use App\Services\Cameras\DeviceDeletionService;
use App\Jobs\P2p\DeleteDeviceJob;

use App\Livewire\Devices\Concerns\HasDeviceForm;
use App\Livewire\Devices\Concerns\HasDeviceValidation;
use App\Livewire\Devices\Concerns\HasCloudAccounts;
use App\Livewire\Devices\Concerns\HasHikConnect;
use App\Livewire\Devices\Concerns\HasDahuaP2p;
use App\Livewire\Devices\Concerns\HasAutoRegister;
use App\Livewire\Devices\Concerns\HasDeviceDeletion;

class Devices extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    use HasDeviceForm;
    use HasDeviceValidation;
    use HasCloudAccounts;
    use HasHikConnect;
    use HasDahuaP2p;
    use HasAutoRegister;
    use HasDeviceDeletion;

    #[Locked]
    public ?int $siteId = null;

    public string $search = '';
    public string $filterType = '';
    public string $filterStatus = '';

    public function mount(Site $site): void
    {
        $this->authorize('viewAny', [Device::class, $site]);

        $this->siteId = $site->id;
    }

    protected function getSite(): Site
    {
        abort_if($this->siteId === null, 404);

        $site = Site::findOrFail($this->siteId);

        $this->authorize('viewAny', [Device::class, $site]);

        return $site;
    }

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

    public function refreshDeviceStatus(): void
    {
        $this->getSite();
    }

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
