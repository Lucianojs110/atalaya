<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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

trait HasCloudAccounts
{
    public $cloudAccountId = null;

    public bool $newCloudAccount = false;

    public string $cloudAccountName = '';

    public string $cloudUsername = '';

    public string $cloudPassword = '';

    #[Locked]
    public array $cloudDevices = [];

    #[Locked]
    public array $cloudChannels = [];

    public array $selectedChannels = [];

    #[Computed]
    public function cloudAccounts()
    {
        if (! auth()->user()->isSuperAdmin()) {
            return collect();
        }

        return CloudAccount::query()
            ->hikConnect()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    protected function authorizeHikConnect(): void
    {
        abort_unless(
            auth()->user()->isSuperAdmin(),
            403
        );

        $site = $this->getSite();

        if ($this->deviceId) {

            $device = $site->devices()
                ->findOrFail($this->deviceId);

            $this->authorize('update', $device);
        } else {

            $this->authorize('create', [
                Device::class,
                $site,
            ]);
        }
    }

    protected function resetCloudForm(): void
    {
        $this->reset([
            'cloudAccountId',
            'newCloudAccount',
            'cloudAccountName',
            'cloudUsername',
            'cloudPassword',
            'cloudDevices',
            'cloudChannels',
            'selectedChannels',
        ]);
    }

    protected function resetCloudDevices(): void
    {
        $this->cloudDevices = [];
        $this->cloudChannels = [];
        $this->selectedChannels = [];
        $this->serialNumber = '';
    }

    public function updatedCloudAccountId(): void
    {
        $this->resetCloudDevices();

        $this->resetValidation();
    }

    public function toggleNewCloudAccount(): void
    {
        $this->authorizeHikConnect();

        $this->newCloudAccount = ! $this->newCloudAccount;

        $this->cloudAccountId = null;

        $this->reset([
            'cloudAccountName',
            'cloudUsername',
            'cloudPassword',
        ]);

        $this->resetCloudDevices();

        $this->resetValidation();
    }

    protected function getCloudAccount(): CloudAccount
    {
        $this->authorizeHikConnect();

        $account = CloudAccount::query()
            ->hikConnect()
            ->active()
            ->find($this->cloudAccountId);

        if (! $account) {
            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'Seleccioná una cuenta Hik-Connect válida.',
            ]);
        }

        return $account;
    }
}
