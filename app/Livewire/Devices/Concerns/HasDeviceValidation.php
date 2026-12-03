<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\Device;
use Illuminate\Validation\Rule;

trait HasDeviceValidation
{
    protected function rules(): array
    {
        $isP2p = $this->connectionType === Device::CONNECTION_P2P;

        $isAutoRegister = $this->isAutoRegister();

        $isRemote = $isP2p || $isAutoRegister;

        /*
        |--------------------------------------------------------------------------
        | Conexiones permitidas según fabricante
        |--------------------------------------------------------------------------
        */

        $allowedConnections = match ($this->brand) {

            Device::BRAND_DAHUA => [
                Device::CONNECTION_DIRECT,
                Device::CONNECTION_VPN,
                Device::CONNECTION_P2P,
                Device::CONNECTION_AUTO_REGISTER,
            ],

            Device::BRAND_EZVIZ => [
                Device::CONNECTION_DIRECT,
                Device::CONNECTION_VPN,
                Device::CONNECTION_P2P,
            ],

            default => [
                Device::CONNECTION_DIRECT,
                Device::CONNECTION_VPN,
            ],
        };

        /*
        |--------------------------------------------------------------------------
        | Validaciones generales
        |--------------------------------------------------------------------------
        */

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
                Rule::in($allowedConnections),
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

    /*
    |--------------------------------------------------------------------------
    | Nombres de atributos para mensajes de validación
    |--------------------------------------------------------------------------
    */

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

            // Cuenta Cloud
            'cloudAccountId' => 'cuenta Cloud',
            'cloudAccountName' => 'nombre de la cuenta',
            'cloudUsername' => 'usuario de la cuenta',
            'cloudPassword' => 'contraseña de la cuenta',
            'selectedChannels' => 'canales seleccionados',
            'selectedChannels.*' => 'canal',

            // Autenticación EZVIZ
            'ezvizCaptchaCode' => 'código CAPTCHA',
            'ezvizVerificationCode' => 'código de verificación',
        ];
    }
}
