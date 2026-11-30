<?php

namespace App\Livewire\Devices;

use App\Livewire\Sites\Devices as SiteDevices;
use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use Livewire\Attributes\On;

class Form extends SiteDevices
{
    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(?Site $site = null): void
    {
        if ($site) {
            parent::mount($site);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Editar dispositivo
    |--------------------------------------------------------------------------
    */

    #[On('edit-device')]
    public function openEdit(int $deviceId): void
    {
        $device = Device::query()
            ->accessibleBy(auth()->user())
            ->findOrFail($deviceId);

        $this->authorize('update', $device);

        $this->siteId = $device->site_id;

        parent::edit($deviceId);
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $site = null;
        $gateways = collect();

        if (isset($this->siteId)) {

            $site = $this->getSite();

            if (auth()->user()->can('create', [Device::class, $site])) {

                $gateways = Gateway::forSite($site->id)
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                        'is_active',
                    ]);
            }
        }

        return view('livewire.devices.form', [
            'site' => $site,
            'gateways' => $gateways,
        ]);
    }
}
