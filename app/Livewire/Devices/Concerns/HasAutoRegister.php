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

trait HasAutoRegister
{
    public function isAutoRegister(): bool
    {
        return $this->brand === Device::BRAND_DAHUA
            && $this->connectionType === Device::CONNECTION_AUTO_REGISTER;
    }

    protected function getAutoRegisterDevice(
        int $deviceId
    ): Device {

        $site = $this->getSite();

        $device = $site->devices()
            ->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (! $device->usesDahuaAutoRegister()) {

            throw ValidationException::withMessages([
                'connectionType' =>
                'El dispositivo no utiliza Registro activo.',
            ]);
        }

        return $device;
    }

    public function syncAutoRegister(int $deviceId): void
    {
        $device = $this->getAutoRegisterDevice($deviceId);

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        try {

            app(DeviceSyncService::class)->sync($device);

            $device->refresh();

            $message = $device->isOnline()
                ? 'Dispositivo conectado correctamente.'
                : 'Dispositivo autorizado. Esperando conexión del DVR.';

            session()->flash(
                'device-success',
                $message
            );
        } catch (Throwable $exception) {

            session()->flash(
                'device-error',
                'No se pudo sincronizar el dispositivo con Dahua SDK.'
            );
        }

        $this->dispatch('devices-updated');
    }

    public function checkAutoRegister(int $deviceId): void
    {
        $device = $this->getAutoRegisterDevice($deviceId);

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        try {

            $response = app(DeviceSyncService::class)
                ->refreshAutoRegisterStatus($device);

            $message = match ($response['status'] ?? null) {

                'online' => 'El dispositivo está conectado.',

                'waiting' => 'Esperando conexión del DVR.',

                'connecting' => 'El DVR está intentando conectarse.',

                'offline' => 'El dispositivo está desconectado.',

                'error' => 'El SDK informó un error de conexión.',

                default => 'Estado del dispositivo desconocido.',
            };

            session()->flash(
                ($response['status'] ?? null) === 'error'
                    ? 'device-error'
                    : 'device-success',
                $message
            );
        } catch (Throwable $exception) {

            session()->flash(
                'device-error',
                'No se pudo consultar el estado del dispositivo.'
            );
        }

        $this->dispatch('devices-updated');
    }
}
