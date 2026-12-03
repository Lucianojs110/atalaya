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

trait HasDahuaP2p
{
    protected function getP2pDevice(int $deviceId): Device
    {
        $site = $this->getSite();

        $device = $site->devices()->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (! $device->usesP2p()) {
            throw ValidationException::withMessages([
                'p2p' => 'El dispositivo no utiliza conexión P2P.',
            ]);
        }

        if (! $device->supportsP2p()) {
            throw ValidationException::withMessages([
                'p2p' => 'El fabricante no es compatible con P2P.',
            ]);
        }

        return $device;
    }

    public function connectP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        if (! $device->isP2pConfigured()) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene la configuración P2P completa.'
            );

            return;
        }

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'El dispositivo ya está intentando conectarse.'
            );

            return;
        }

        $device->requestP2pConnection();

        ConnectP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de conexión P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    public function disconnectP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        $device->requestP2pDisconnection();

        DisconnectP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de desconexión P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    public function restartP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        if (! $device->isP2pConfigured()) {

            session()->flash(
                'device-error',
                'La configuración P2P está incompleta.'
            );

            return;
        }

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'Hay una conexión P2P en proceso.'
            );

            return;
        }

        $device->requestP2pConnection();

        RestartP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de reinicio P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    public function checkP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active || ! $device->isP2pConnected()) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene una conexión P2P activa.'
            );

            return;
        }

        CheckP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Comprobación de conexión P2P solicitada.'
        );

        $this->dispatch('devices-updated');
    }

    public function refreshP2pStatus(): void
    {
        $this->refreshDeviceStatus();
    }

    public function releaseP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'Hay una conexión P2P en proceso.'
            );

            return;
        }

        if (blank($device->p2p_container_name)) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene un túnel P2P asignado.'
            );

            return;
        }

        $device->requestP2pDisconnection();

        ReleaseP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de liberación P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }
}
