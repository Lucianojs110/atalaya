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

trait HasHikConnect
{
    public function isHikConnect(): bool
    {
        return $this->brand === Device::BRAND_HIKVISION
            && $this->connectionType === Device::CONNECTION_P2P;
    }

    public function loadCloudDevices(): void
    {
        $this->authorizeHikConnect();

        abort_unless($this->isHikConnect(), 422);

        // La importación se utiliza para dispositivos nuevos.
        abort_if($this->deviceId !== null, 422);

        $this->resetCloudDevices();

        $this->resetValidation();

        $service = app(HikConnectImportService::class);

        if ($this->newCloudAccount) {

            $this->validate([
                'cloudAccountName' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudUsername' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudPassword' => [
                    'required',
                    'string',
                    'max:255',
                ],
            ]);

            $account = new CloudAccount([
                'name' => trim($this->cloudAccountName),
                'provider' => CloudAccount::PROVIDER_HIKCONNECT,
                'username' => trim($this->cloudUsername),
                'password' => $this->cloudPassword,
                'is_active' => true,
            ]);

            try {

                $this->cloudDevices = $service
                    ->listDevices($account);

                $account->save();

                $this->cloudAccountId = $account->id;

                $this->newCloudAccount = false;

                $this->reset([
                    'cloudAccountName',
                    'cloudUsername',
                    'cloudPassword',
                ]);

                unset($this->cloudAccounts);
            } catch (Throwable $exception) {

                $this->cloudPassword = '';

                $this->addError(
                    'cloudAccountId',
                    'No se pudo conectar con Hik-Connect. '
                        . 'Revisá las credenciales y la disponibilidad del servicio.'
                );

                return;
            }
        } else {

            $account = $this->getCloudAccount();

            try {

                $this->cloudDevices = $service
                    ->listDevices($account);
            } catch (Throwable $exception) {

                $this->addError(
                    'cloudAccountId',
                    'No se pudieron consultar los dispositivos de la cuenta.'
                );

                return;
            }
        }

        if (empty($this->cloudDevices)) {

            $this->addError(
                'cloudAccountId',
                'No se encontraron dispositivos en esta cuenta.'
            );
        }
    }

    public function updatedSerialNumber(): void
    {
        if (! $this->isHikConnect() || $this->deviceId) {
            return;
        }

        $this->authorizeHikConnect();

        $this->cloudChannels = [];

        $this->selectedChannels = [];

        $device = collect($this->cloudDevices)
            ->firstWhere('serial', $this->serialNumber);

        if (! $device) {
            return;
        }

        $this->name = $device['name']
            ?: $this->serialNumber;

        $this->cloudChannels = collect(
            $device['channels'] ?? []
        )
            ->filter(
                fn($channel) =>
                isset($channel['channel'])
                    && (int) $channel['channel'] >= 1
                    && (int) $channel['channel'] <= 256
            )
            ->values()
            ->all();

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();

        $this->channelsCount = max(
            1,
            (int) collect($this->cloudChannels)->max('channel')
        );

        if (
            count($this->cloudChannels) > 1
            || $this->channelsCount > 1
        ) {
            if ($this->type === Device::TYPE_IP_CAMERA) {
                $this->type = Device::TYPE_DVR;
            }
        }

        $this->resetValidation([
            'serialNumber',
            'selectedChannels',
            'name',
        ]);
    }

    public function selectAllCloudChannels(): void
    {
        $this->authorizeHikConnect();

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();
    }

    public function clearCloudChannels(): void
    {
        $this->authorizeHikConnect();

        $this->selectedChannels = [];
    }

    protected function saveHikConnect(): void
    {
        $this->authorizeHikConnect();

        $site = $this->getSite();

        /*
    |--------------------------------------------------------------------------
    | Editar dispositivo existente
    |--------------------------------------------------------------------------
    */

        if ($this->deviceId) {

            $device = $site->devices()
                ->findOrFail($this->deviceId);

            $this->authorize('update', $device);

            if (! $device->usesHikConnect()) {

                throw ValidationException::withMessages([
                    'connectionType' =>
                    'No se permite convertir un dispositivo existente '
                        . 'a Hik-Connect.',
                ]);
            }

            $this->validate([
                'name' => 'required|string|max:255',
                'model' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:5000',
            ]);

            $device->update([
                'name' => trim($this->name),
                'model' => $this->model ?: null,
                'notes' => $this->notes ?: null,
            ]);

            $this->closeModal();

            $this->dispatch('devices-updated');

            session()->flash(
                'device-success',
                'Dispositivo Hik-Connect actualizado correctamente.'
            );

            return;
        }

        /*
    |--------------------------------------------------------------------------
    | Validar importación
    |--------------------------------------------------------------------------
    */

        $this->validate([
            'cloudAccountId' => 'required|integer',

            'serialNumber' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9-]+$/',
            ],

            'name' => 'required|string|max:255',

            'type' => [
                'required',
                Rule::in([
                    Device::TYPE_DVR,
                    Device::TYPE_NVR,
                    Device::TYPE_IP_CAMERA,
                ]),
            ],

            'model' => 'nullable|string|max:255',

            'selectedChannels' => [
                'required',
                'array',
                'min:1',
                'max:256',
            ],

            'selectedChannels.*' => [
                'required',
                'integer',
                'min:1',
                'max:256',
                'distinct',
            ],

            'isActive' => 'boolean',

            'notes' => 'nullable|string|max:5000',
        ]);

        $account = $this->getCloudAccount();

        /*
    |--------------------------------------------------------------------------
    | Importar dispositivo
    |--------------------------------------------------------------------------
    */

        try {

            $device = app(HikConnectImportService::class)
                ->import(
                    site: $site,
                    account: $account,
                    serial: $this->serialNumber,
                    selectedChannels: $this->selectedChannels,
                    data: [
                        'name' => trim($this->name),
                        'type' => $this->type,
                        'model' => $this->model ?: null,
                        'is_active' => $this->isActive,
                        'notes' => $this->notes ?: null,
                    ]
                );
        } catch (ValidationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            $this->addError(
                'serialNumber',
                'No se pudo importar el dispositivo Hik-Connect.'
            );

            return;
        }

        $camerasCount = $device->cameras()->count();

        $this->closeModal();

        $this->dispatch('devices-updated');

        session()->flash(
            'device-success',
            "Dispositivo importado correctamente. "
                . "Se agregaron {$camerasCount} cámaras."
        );
    }
}
