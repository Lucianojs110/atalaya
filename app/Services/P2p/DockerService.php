<?php

namespace App\Services\P2p;

use RuntimeException;
use Symfony\Component\Process\Process;
use App\Models\Device;

class DockerService
{
    public function containerExists(string $name): bool
    {
        $this->validateName($name);

        $process = $this->execute([
            'container',
            'inspect',
            $name,
        ]);

        if ($process->isSuccessful()) {
            return true;
        }

        if (str_contains($process->getErrorOutput(), 'No such')) {
            return false;
        }

        throw new RuntimeException(
            'No se pudo consultar el contenedor Docker.'
        );
    }

    public function isRunning(string $name): bool
    {
        $this->validateName($name);

        if (!$this->containerExists($name)) {
            return false;
        }

        $process = $this->execute([
            'inspect',
            '--format',
            '{{.State.Running}}',
            $name,
        ]);

        $this->ensureSuccessful($process);

        return trim($process->getOutput()) === 'true';
    }

    public function start(string $name): void
    {
        $this->validateName($name);

        $process = $this->execute([
            'start',
            $name,
        ]);

        $this->ensureSuccessful($process);
    }

    public function stop(string $name): void
    {
        $this->validateName($name);

        if (!$this->isRunning($name)) {
            return;
        }

        $process = $this->execute([
            'stop',
            '--time',
            '10',
            $name,
        ]);

        $this->ensureSuccessful($process);
    }

    public function restart(string $name): void
    {
        $this->validateName($name);

        $process = $this->execute([
            'restart',
            '--time',
            '10',
            $name,
        ]);

        $this->ensureSuccessful($process);
    }

    public function remove(string $name): void
    {
        $this->validateName($name);

        if (!$this->containerExists($name)) {
            return;
        }

        $this->stop($name);

        $process = $this->execute([
            'rm',
            $name,
        ]);

        $this->ensureSuccessful($process);
    }

    public function logs(string $name, int $lines = 50): string
    {
        $this->validateName($name);

        $lines = max(1, min($lines, 500));

        $process = $this->execute([
            'logs',
            '--tail',
            (string) $lines,
            $name,
        ]);

        $this->ensureSuccessful($process);

        return trim(
            $process->getOutput() .
                PHP_EOL .
                $process->getErrorOutput()
        );
    }

    public function containerName(int $deviceId): string
    {
        return config(
            'p2p.docker.container_prefix',
            'atalaya-p2p-'
        ) . $deviceId;
    }

    protected function execute(
        array $arguments,
        array $environment = [],
        int $timeout = 60
    ): Process {
        $process = new Process(
            array_merge(['/usr/bin/docker'], $arguments),
            null,
            $environment
        );

        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }

    protected function ensureSuccessful(Process $process): void
    {
        if (!$process->isSuccessful()) {
            throw new RuntimeException(
                'No se pudo completar la operación Docker.'
            );
        }
    }

    protected function validateName(string $name): void
    {
        $prefix = config(
            'p2p.docker.container_prefix',
            'atalaya-p2p-'
        );

        $pattern = '/^' . preg_quote($prefix, '/') . '[0-9]+$/D';

        if (!preg_match($pattern, $name)) {
            throw new RuntimeException(
                'Nombre de contenedor P2P inválido.'
            );
        }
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

        if ($this->containerExists($name)) {
            throw new RuntimeException(
                'Ya existe un contenedor para este dispositivo.'
            );
        }

        $start = (int) config('p2p.ports.start', 18554);
        $end = (int) config('p2p.ports.end', 19554);

        if ($port < $start || $port > $end) {
            throw new RuntimeException(
                'Puerto P2P fuera del rango permitido.'
            );
        }

        $image = config('p2p.dahua.image');

        $internalPort = (int) config(
            'p2p.dahua.internal_port',
            8554
        );

        $bindAddress = config(
            'p2p.docker.bind_address',
            '127.0.0.1'
        );

        $process = $this->execute(
            [
                'run',
                '-d',
                '--name',
                $name,

                '--restart',
                'unless-stopped',

                '--label',
                'atalaya.managed=true',

                '--label',
                'atalaya.device_id=' . $device->id,

                '--label',
                'atalaya.brand=dahua',

                '--publish',
                "{$bindAddress}:{$port}:{$internalPort}",

                '--log-opt',
                'max-size=10m',

                '--log-opt',
                'max-file=3',

                '--env',
                'DAHUA_SERIAL',

                '--env',
                'DAHUA_USERNAME',

                '--env',
                'DAHUA_PASSWORD',

                $image,
            ],
            [
                'DAHUA_SERIAL' => $device->serial_number,
                'DAHUA_USERNAME' => $device->username,
                'DAHUA_PASSWORD' => $device->password,
            ],
            120
        );

        $this->ensureSuccessful($process);

        return $name;
    }

    public function isDahuaTunnelReady(string $name): bool
    {
        if (!$this->isRunning($name)) {
            return false;
        }

        $process = $this->execute([
            'logs',
            '--since',
            '5m',
            '--tail',
            '100',
            $name,
        ]);

        $this->ensureSuccessful($process);

        $logs = $process->getOutput()
            . PHP_EOL
            . $process->getErrorOutput();

        return str_contains(
            $logs,
            'Dahua P2P tunnel ready'
        ) && str_contains(
            $logs,
            'Dahua P2P bridge listening'
        );
    }
}
