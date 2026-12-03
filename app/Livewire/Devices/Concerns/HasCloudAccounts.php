<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\CloudAccount;
use App\Models\Device;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait HasCloudAccounts
{
    /*
    |--------------------------------------------------------------------------
    | Propiedades compartidas
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | Identificar proveedor Cloud
    |--------------------------------------------------------------------------
    */

    protected function resolveCloudProvider(): ?string
    {
        if ($this->connectionType !== Device::CONNECTION_P2P) {
            return null;
        }

        return match ($this->brand) {
            Device::BRAND_HIKVISION =>
            CloudAccount::PROVIDER_HIKCONNECT,

            Device::BRAND_EZVIZ =>
            CloudAccount::PROVIDER_EZVIZ,

            default => null,
        };
    }

    public function usesCloudConnection(): bool
    {
        return $this->resolveCloudProvider() !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Cuentas disponibles
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function cloudAccounts()
    {
        if (! auth()->user()->isSuperAdmin()) {
            return collect();
        }

        $provider = $this->resolveCloudProvider();

        if (! $provider) {
            return collect();
        }

        return CloudAccount::query()
            ->where('provider', $provider)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /*
    |--------------------------------------------------------------------------
    | Autorización compartida
    |--------------------------------------------------------------------------
    */

    protected function authorizeCloud(): void
    {
        abort_unless(
            auth()->user()->isSuperAdmin(),
            403
        );

        abort_unless(
            $this->usesCloudConnection(),
            422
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

    /*
    |--------------------------------------------------------------------------
    | Autorización Hik-Connect
    |--------------------------------------------------------------------------
    */

    protected function authorizeHikConnect(): void
    {
        abort_unless(
            $this->isHikConnect(),
            422
        );

        $this->authorizeCloud();
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar formulario Cloud
    |--------------------------------------------------------------------------
    */

    protected function resetCloudForm(): void
    {
        if (method_exists($this, 'resetEzvizAuth')) {
            $this->resetEzvizAuth();
        }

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

        unset($this->cloudAccounts);
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar dispositivos y canales
    |--------------------------------------------------------------------------
    */

    protected function resetCloudDevices(): void
    {
        $this->cloudDevices = [];

        $this->cloudChannels = [];

        $this->selectedChannels = [];

        $this->serialNumber = '';
    }

    /*
    |--------------------------------------------------------------------------
    | Cambio de cuenta
    |--------------------------------------------------------------------------
    */

    public function updatedCloudAccountId(): void
    {
        $this->authorizeCloud();

        abort_if($this->deviceId !== null, 422);

        if (method_exists($this, 'resetEzvizAuth')) {
            $this->resetEzvizAuth();
        }

        $this->resetCloudDevices();

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Agregar nueva cuenta
    |--------------------------------------------------------------------------
    */

    public function toggleNewCloudAccount(): void
    {
        $this->authorizeCloud();

        abort_if($this->deviceId !== null, 422);

        if (method_exists($this, 'resetEzvizAuth')) {
            $this->resetEzvizAuth();
        }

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

    /*
    |--------------------------------------------------------------------------
    | Obtener cuenta seleccionada
    |--------------------------------------------------------------------------
    */

    protected function getCloudAccount(): CloudAccount
    {
        $this->authorizeCloud();

        $provider = $this->resolveCloudProvider();

        $account = CloudAccount::query()
            ->where('provider', $provider)
            ->active()
            ->find($this->cloudAccountId);

        if (! $account) {

            $providerLabel = match ($provider) {
                CloudAccount::PROVIDER_HIKCONNECT =>
                'Hik-Connect',

                CloudAccount::PROVIDER_EZVIZ =>
                'EZVIZ',

                default => 'Cloud',
            };

            throw ValidationException::withMessages([
                'cloudAccountId' =>
                "Seleccioná una cuenta {$providerLabel} válida.",
            ]);
        }

        return $account;
    }
}
