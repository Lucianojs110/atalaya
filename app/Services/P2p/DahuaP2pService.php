<?php

namespace App\Services\P2p;

use App\Models\Device;
use App\Services\P2p\Contracts\P2pConnectorInterface;
use InvalidArgumentException;
use RuntimeException;

class DahuaP2pService implements P2pConnectorInterface
{
    /*
    |--------------------------------------------------------------------------
    | Compatibilidad
    |--------------------------------------------------------------------------
    */

    public function supports(Device $device): bool
    {
        return $device->brand === Device::BRAND_DAHUA
            && $device->usesP2p();
    }

    /*
    |--------------------------------------------------------------------------
    | Conectar
    |--------------------------------------------------------------------------
    */

    public function connect(Device $device): void
    {
        $this->validateDevice($device);

        if (! config('p2p.enabled')) {
            throw new RuntimeException(
                'El servicio P2P está deshabilitado.'
            );
        }

        if (! config('p2p.dahua.enabled')) {
            throw new RuntimeException(
                'El servicio P2P de Dahua está deshabilitado.'
            );
        }

        // Pendiente: implementar la creación del túnel Docker.

        throw new RuntimeException(
            'El gestor de túneles P2P todavía no está implementado.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Desconectar
    |--------------------------------------------------------------------------
    */

    public function disconnect(Device $device): void
    {
        $this->validateCompatibility($device);

        // Pendiente: detener y eliminar el contenedor.

        throw new RuntimeException(
            'La desconexión P2P todavía no está implementada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar
    |--------------------------------------------------------------------------
    */

    public function restart(Device $device): void
    {
        $this->disconnect($device);

        $this->connect($device->refresh());
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar conexión
    |--------------------------------------------------------------------------
    */

    public function isConnected(Device $device): bool
    {
        if (! $this->supports($device)) {
            return false;
        }

        if (! $device->p2p_local_port) {
            return false;
        }

        if (! $device->p2p_container_name) {
            return false;
        }

        // Pendiente: verificar el contenedor y el túnel real.

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Generar URL RTSP
    |--------------------------------------------------------------------------
    */

    public function getRtspUrl(
        Device $device,
        int $channel = 1,
        string $stream = 'main'
    ): string {

        $this->validateDevice($device);

        if (! $device->p2p_local_port) {
            throw new RuntimeException(
                'El dispositivo no tiene un puerto P2P asignado.'
            );
        }

        if (
            $channel < 1
            || $channel > $device->channels_count
        ) {
            throw new InvalidArgumentException(
                'El canal solicitado no es válido.'
            );
        }

        $subtype = match ($stream) {
            'main' => 0,
            'sub' => 1,
            'third' => 2,

            default => throw new InvalidArgumentException(
                'El tipo de stream no es válido.'
            ),
        };

        $host = config(
            'p2p.rtsp_host',
            '127.0.0.1'
        );

        $port = $device->p2p_local_port;

        $username = rawurlencode($device->username);
        $password = rawurlencode($device->password);

        return sprintf(
            'rtsp://%s:%s@%s:%d/cam/realmonitor?channel=%d&subtype=%d',
            $username,
            $password,
            $host,
            $port,
            $channel,
            $subtype
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones internas
    |--------------------------------------------------------------------------
    */

    protected function validateCompatibility(
        Device $device
    ): void {

        if (! $this->supports($device)) {
            throw new InvalidArgumentException(
                'El dispositivo no es compatible con Dahua P2P.'
            );
        }
    }

    protected function validateDevice(
        Device $device
    ): void {

        $this->validateCompatibility($device);

        if (! $device->is_active) {
            throw new RuntimeException(
                'El dispositivo está deshabilitado.'
            );
        }

        if (blank($device->serial_number)) {
            throw new RuntimeException(
                'El dispositivo no tiene número de serie.'
            );
        }

        if (blank($device->username)) {
            throw new RuntimeException(
                'El dispositivo no tiene usuario configurado.'
            );
        }

        if (blank($device->password)) {
            throw new RuntimeException(
                'El dispositivo no tiene contraseña configurada.'
            );
        }
    }
}
