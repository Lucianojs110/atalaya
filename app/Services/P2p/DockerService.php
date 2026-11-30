<?php

namespace App\Services\P2p;

use App\Models\Device;
use RuntimeException;
use Symfony\Component\Process\Process;

class DockerService
{
    protected const HELPER = '/opt/atalaya-p2p/docker-helper';

    public function containerExists(string $name): bool
    {
        return $this->booleanOperation('exists', $name);
    }

    public function isRunning(string $name): bool
    {
        return $this->booleanOperation('running', $name);
    }

    public function start(string $name): void
    {
        $this->execute('start', $name);
    }

    public function stop(string $name): void
    {
        $this->execute('stop', $name);
    }

    public function restart(string $name): void
    {
        $this->execute('restart', $name);
    }

    public function remove(string $name): void
    {
        $this->execute('remove', $name);
    }

    public function containerName(int $deviceId): string
    {
        return config(
            'p2p.docker.container_prefix',
            'atalaya-p2p-'
        ) . $deviceId;
    }

    public function createDahua(Device $device, int $port): string
    {
        if (!$device->isDahua() || !$device->usesP2p()) {
            throw new RuntimeException(
                'El dispositivo no es compatible con Dahua P2P.'
            );
        }

        if (!$device->hasP2pCredentials()) {
            throw new RuntimeException(
                'Faltan las credenciales P2P del dispositivo.'
            );
        }

        $name = $this->containerName($device->id);

        $this->validateName($name);

        $start = (int) config('p2p.ports.start', 18554);
        $end = (int) config('p2p.ports.end', 19554);

        if ($port < $start || $port > $end) {
            throw new RuntimeException(
                'Puerto P2P fuera del rango permitido.'
            );
        }

        if ($this->containerExists($name)) {
            throw new RuntimeException(
                'Ya existe un contenedor para este dispositivo.'
            );
        }

        $credentials = json_encode([
            'DAHUA_SERIAL' => $device->serial_number,
            'DAHUA_USERNAME' => $device->username,
            'DAHUA_PASSWORD' => $device->password,
        ], JSON_THROW_ON_ERROR);

        $this->execute(
            'create',
            $name,
            [(string) $port],
            $credentials,
            130
        );

        return $name;
    }

    public function isDahuaTunnelReady(string $name): bool
    {
        return $this->booleanOperation('ready', $name);
    }

    protected function booleanOperation(
        string $action,
        string $name
    ): bool {
        $process = $this->execute($action, $name);

        $output = trim($process->getOutput());

        return match ($output) {
            'true' => true,
            'false' => false,
            default => throw new RuntimeException(
                'Respuesta inválida del intermediario P2P.'
            ),
        };
    }

    protected function execute(
        string $action,
        string $name,
        array $arguments = [],
        ?string $input = null,
        int $timeout = 130
    ): Process {

        $this->validateName($name);

        $process = new Process(
            array_merge([
                '/usr/bin/sudo',
                '-n',
                self::HELPER,
                $action,
                $name,
            ], $arguments)
        );

        if ($input !== null) {
            $process->setInput($input);
        }

        $process->setTimeout($timeout);

        $process->run();

        if (!$process->isSuccessful()) {

            $error = trim($process->getErrorOutput());

            $allowedErrors = [
                'Contenedor no administrado por Atalaya',
                'Contenedor inexistente',
                'El contenedor ya existe',
                'Puerto fuera del rango permitido',
                'Nombre de contenedor invalido',
                'Credenciales invalidas',
                'No se pudo consultar Docker',
                'No se pudo detener el contenedor',
                'No se pudo comprobar el tunel',
            ];

            throw new RuntimeException(
                in_array($error, $allowedErrors, true)
                    ? $error
                    : 'No se pudo completar la operación P2P.'
            );
        }

        return $process;
    }

    protected function validateName(string $name): void
    {
        if (!preg_match(
            '/^atalaya-p2p-[1-9][0-9]{0,18}$/D',
            $name
        )) {
            throw new RuntimeException(
                'Nombre de contenedor P2P inválido.'
            );
        }
    }
}
