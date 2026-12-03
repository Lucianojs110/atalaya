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

trait HasDeviceDeletion
{
    public bool $showDeleteModal = false;

    #[\Livewire\Attributes\Locked]
    public ?int $deleteDeviceId = null;

    public string $deleteDeviceName = '';

    public function confirmDelete(int $deviceId): void
    {
        $site = $this->getSite();

        $device = $site->devices()
            ->findOrFail($deviceId);

        $this->authorize('delete', $device);

        $this->deleteDeviceId = $device->id;

        $this->deleteDeviceName = $device->name;

        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->reset([
            'showDeleteModal',
            'deleteDeviceId',
            'deleteDeviceName',
        ]);
    }

    public function deleteDevice(): void
    {
        if (! $this->deleteDeviceId) {
            return;
        }

        $site = $this->getSite();

        $device = $site->devices()
            ->findOrFail($this->deleteDeviceId);

        $this->authorize('delete', $device);

        try {

            if ($device->usesDahuaP2p()) {
                DeleteDeviceJob::dispatch($device->id);

                $this->cancelDelete();

                session()->flash(
                    'device-success',
                    'Eliminación del dispositivo solicitada.'
                );

                $this->dispatch('devices-updated');

                return;
            }

            app(DeviceDeletionService::class)->delete($device);
        } catch (Throwable $exception) {

            $this->cancelDelete();

            session()->flash(
                'device-error',
                'No se pudo eliminar el dispositivo: '
                    . $exception->getMessage()
            );

            $this->dispatch('devices-updated');

            return;
        }
        $this->cancelDelete();

        $this->resetPage();

        session()->flash(
            'device-success',
            'Dispositivo eliminado correctamente.'
        );

        $this->dispatch('devices-updated');
    }
}
