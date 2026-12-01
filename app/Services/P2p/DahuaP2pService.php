<?php

namespace App\Services\P2p;

use App\Models\Device;
use App\Services\P2p\Contracts\P2pConnectorInterface;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class DahuaP2pService implements P2pConnectorInterface
{
    public function __construct(
        protected DockerService $docker,
        protected P2pPortAllocator $portAllocator
    ) {}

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
        $this->validateEnabled();

        Cache::lock(
            "p2p:device:{$device->id}",
            300
        )->block(10, function () use ($device) {

            $device->refresh();

            $this->validateDevice($device);

            $name = $this->docker->containerName(
                $device->id
            );

            try {

                $device->forceFill([
                    'p2p_status' => Device::P2P_CONNECTING,
                    'p2p_last_error' => null,
                    'p2p_last_checked_at' => now(),
                ])->save();

                /*
                |--------------------------------------------------------------------------
                | Contenedor existente
                |--------------------------------------------------------------------------
                */

                if ($this->docker->containerExists($name)) {

                    if (
                        !$device->p2p_local_port
                        || $device->p2p_container_name !== $name
                    ) {
                        throw new RuntimeException(
                            'Existe un contenedor P2P que todavía no está registrado en Atalaya.'
                        );
                    }
                    if (!$this->docker->isRunning($name)) {
                        $this->docker->start($name);
                    } else {
                        $this->docker->restart($name);
                    }
                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Reservar puerto
                    |--------------------------------------------------------------------------
                    */

                    $port = Cache::lock(
                        'p2p:port-allocation',
                        30
                    )->block(10, function () use ($device, $name) {

                        $port = $this->portAllocator->allocate(
                            $device
                        );

                        $device->forceFill([
                            'p2p_local_port' => $port,
                            'p2p_container_name' => $name,
                        ])->save();

                        return $port;
                    });

                    /*
                    |--------------------------------------------------------------------------
                    | Crear contenedor
                    |--------------------------------------------------------------------------
                    */

                    $this->docker->createDahua(
                        $device,
                        $port
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Esperar establecimiento del túnel
                |--------------------------------------------------------------------------
                */

                $this->waitForTunnel($name);

                $device->forceFill([
                    'p2p_status' => Device::P2P_CONNECTED,
                    'p2p_connected_at' => now(),
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' => null,
                ])->save();
            } catch (Throwable $exception) {

                $device->forceFill([
                    'p2p_status' => Device::P2P_ERROR,
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' => $this->safeError(
                        $exception,
                        $device
                    ),
                ])->save();

                throw new RuntimeException(
                    $this->safeError($exception, $device)
                );
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Desconectar
    |--------------------------------------------------------------------------
    */

    public function disconnect(Device $device): void
    {
        $this->validateCompatibility($device);

        Cache::lock(
            "p2p:device:{$device->id}",
            300
        )->block(10, function () use ($device) {

            $device->refresh();

            try {

                $name = $device->p2p_container_name;

                if ($name) {

                    if (
                        $name !== $this->docker->containerName(
                            $device->id
                        )
                    ) {
                        throw new RuntimeException(
                            'El contenedor no corresponde al dispositivo.'
                        );
                    }

                    if ($this->docker->containerExists($name)) {
                        $this->docker->stop($name);
                    }
                }

                $device->forceFill([
                    'p2p_status' => Device::P2P_DISCONNECTED,
                    'p2p_connected_at' => null,
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' => null,
                ])->save();
            } catch (Throwable $exception) {

                $device->forceFill([
                    'p2p_status' => Device::P2P_ERROR,
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' => $this->safeError(
                        $exception,
                        $device
                    ),
                ])->save();

                throw new RuntimeException(
                    $this->safeError($exception, $device)
                );
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar
    |--------------------------------------------------------------------------
    */

    public function restart(Device $device): void
    {
        $this->validateDevice($device);
        $this->validateEnabled();

        $this->disconnect($device);

        $this->connect($device->refresh());
    }

    public function release(Device $device): void
    {
        $this->validateCompatibility($device);

        Cache::lock(
            "p2p:device:{$device->id}",
            300
        )->block(10, function () use ($device) {

            $device->refresh();

            $this->validateCompatibility($device);

            $expectedName = $this->docker
                ->containerName($device->id);

            $containerName = $device->p2p_container_name;

            try {

                if (
                    filled($containerName)
                    && $containerName !== $expectedName
                ) {
                    throw new RuntimeException(
                        'El contenedor asignado no corresponde al dispositivo.'
                    );
                }

                if ($this->docker->containerExists($expectedName)) {

                    if (blank($containerName)) {
                        throw new RuntimeException(
                            'Existe un contenedor P2P no registrado.'
                        );
                    }

                    $this->docker->remove($expectedName);
                }

                /*
             * Liberar los recursos solamente después
             * de eliminar correctamente el contenedor.
             */

                $device->forceFill([
                    'p2p_status' => Device::P2P_DISCONNECTED,
                    'p2p_local_port' => null,
                    'p2p_container_name' => null,
                    'p2p_connected_at' => null,
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' => null,

                    'status' => Device::STATUS_UNKNOWN,
                    'last_checked_at' => null,
                    'last_error' => null,
                ])->save();
            } catch (Throwable $exception) {

                $device->forceFill([
                    'p2p_status' => Device::P2P_ERROR,
                    'p2p_last_checked_at' => now(),
                    'p2p_last_error' =>
                    'No se pudo liberar la conexión P2P.',
                ])->save();

                throw new RuntimeException(
                    'No se pudo liberar la conexión P2P.'
                );
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar conexión
    |--------------------------------------------------------------------------
    */

    public function isConnected(Device $device): bool
    {
        if (!$this->supports($device)) {
            return false;
        }

        if (!$device->p2p_local_port) {
            return false;
        }

        if (!$device->p2p_container_name) {
            return false;
        }

        if (
            $device->p2p_container_name
            !== $this->docker->containerName($device->id)
        ) {
            return false;
        }

        try {

            if (!$this->docker->isRunning(
                $device->p2p_container_name
            )) {
                return false;
            }

            return $this->isRtspPortReachable(
                $device->p2p_local_port
            );
        } catch (Throwable) {
            return false;p2p.php
        }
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

        if (!$device->p2p_local_port) {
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
    | Esperar túnel P2P
    |--------------------------------------------------------------------------
    */

    protected function waitForTunnel(string $name): void
    {
        $timeout = (int) config(
            'p2p.connection.timeout',
            60
        );

        $deadline = microtime(true) + $timeout;

        do {

            if ($this->docker->isDahuaTunnelReady($name)) {
                return;
            }

            sleep(2);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'No se pudo establecer el túnel Dahua P2P dentro del tiempo esperado.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar puerto RTSP
    |--------------------------------------------------------------------------
    */

    protected function isRtspPortReachable(int $port): bool
    {
        $host = config(
            'p2p.rtsp_host',
            '127.0.0.1'
        );

        $socket = @stream_socket_client(
            "tcp://{$host}:{$port}",
            $errno,
            $error,
            3
        );

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Validar configuración P2P
    |--------------------------------------------------------------------------
    */

    protected function validateEnabled(): void
    {
        if (!config('p2p.enabled')) {
            throw new RuntimeException(
                'El servicio P2P está deshabilitado.'
            );
        }

        if (!config('p2p.dahua.enabled')) {
            throw new RuntimeException(
                'El servicio P2P de Dahua está deshabilitado.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones internas
    |--------------------------------------------------------------------------
    */

    protected function validateCompatibility(
        Device $device
    ): void {

        if (!$this->supports($device)) {
            throw new InvalidArgumentException(
                'El dispositivo no es compatible con Dahua P2P.'
            );
        }
    }

    protected function validateDevice(
        Device $device
    ): void {

        $this->validateCompatibility($device);

        if (!$device->is_active) {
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

    /*
    |--------------------------------------------------------------------------
    | Protección de credenciales en errores
    |--------------------------------------------------------------------------
    */

    protected function safeError(
        Throwable $exception,
        Device $device
    ): string {

        $message = $exception->getMessage();

        $credentials = [
            $device->password,
            rawurlencode((string) $device->password),
        ];

        foreach ($credentials as $credential) {

            if (!empty($credential)) {
                $message = str_replace(
                    $credential,
                    '[PROTECTED]',
                    $message
                );
            }
        }

        return mb_substr($message, 0, 2000);
    }
}
