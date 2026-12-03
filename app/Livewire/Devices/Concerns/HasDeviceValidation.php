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

trait HasDeviceValidation
{
    protected function rules(): array
    {
        $isP2p = $this->connectionType === Device::CONNECTION_P2P;
        $isAutoRegister = $this->isAutoRegister();

        $isRemote = $isP2p || $isAutoRegister;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'type' => [
                'required',
                Rule::in([
                    Device::TYPE_DVR,
                    Device::TYPE_NVR,
                    Device::TYPE_IP_CAMERA,
                ]),
            ],

            'brand' => [
                'required',
                Rule::in([
                    Device::BRAND_HIKVISION,
                    Device::BRAND_DAHUA,
                    Device::BRAND_EZVIZ,
                    Device::BRAND_GENERIC,
                ]),
            ],

            'model' => [
                'nullable',
                'string',
                'max:255',
            ],

            'serialNumber' => [
                $isP2p ? 'required' : 'nullable',
                'string',
                'max:255',
            ],

            'connectionType' => [
                'required',

                Rule::in(
                    $this->brand === Device::BRAND_DAHUA
                        ? [
                            Device::CONNECTION_DIRECT,
                            Device::CONNECTION_VPN,
                            Device::CONNECTION_P2P,
                            Device::CONNECTION_AUTO_REGISTER,
                        ]
                        : [
                            Device::CONNECTION_DIRECT,
                            Device::CONNECTION_VPN,
                        ]
                ),
            ],

            'gatewayId' => [
                'nullable',
                'integer',

                Rule::exists('gateways', 'id')
                    ->where('site_id', $this->siteId)
                    ->whereNull('deleted_at'),
            ],

            'host' => [
                $isRemote ? 'nullable' : 'required',
                'string',
                'max:255',
            ],

            'localIp' => [
                'nullable',
                'ip',
            ],

            'rtspPort' => [
                $isRemote ? 'nullable' : 'required',
                'integer',
                'min:1',
                'max:65535',
            ],

            'httpPort' => [
                $isRemote ? 'nullable' : 'required',
                'integer',
                'min:1',
                'max:65535',
            ],

            'username' => [
                'nullable',
                'string',
                'max:255',
            ],

            'password' => [
                'nullable',
                'string',
                'max:255',
            ],

            'channelsCount' => [
                'required',
                'integer',
                'min:1',
                'max:256',
            ],

            'isActive' => [
                'boolean',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'type' => 'tipo de dispositivo',
            'brand' => 'fabricante',
            'model' => 'modelo',
            'serialNumber' => 'número de serie',
            'connectionType' => 'tipo de conexión',
            'gatewayId' => 'gateway',
            'host' => 'host',
            'localIp' => 'IP local',
            'rtspPort' => 'puerto RTSP',
            'httpPort' => 'puerto HTTP',
            'username' => 'usuario',
            'password' => 'contraseña',
            'channelsCount' => 'cantidad de canales',
            'notes' => 'observaciones',
        ];
    }
}
