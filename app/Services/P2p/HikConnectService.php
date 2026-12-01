<?php

namespace App\Services\P2p;

use App\Models\CloudAccount;
use App\Models\CameraStream;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HikConnectService
{
    protected function client(): PendingRequest
    {
        return Http::baseUrl(
            rtrim(config('services.hikconnect.url'), '/')
        )
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(
                config('services.hikconnect.timeout', 60)
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Estado del servicio
    |--------------------------------------------------------------------------
    */

    public function health(): array
    {
        return $this->client()
            ->get('/health')
            ->throw()
            ->json();
    }

    /*
    |--------------------------------------------------------------------------
    | Dispositivos
    |--------------------------------------------------------------------------
    */

    public function listDevices(CloudAccount $account): array
    {
        $this->validateAccount($account);

        $response = $this->client()
            ->post('/devices', [
                'username' => $account->username,
                'password' => $account->password,
            ])
            ->throw()
            ->json();

        if (! ($response['success'] ?? false)) {
            throw new RuntimeException(
                'No se pudieron obtener los dispositivos.'
            );
        }

        if ($account->exists) {

            $account->markConnected();
        } else {

            $account->last_connected_at = now();
            $account->last_error = null;
        }
        return $response['devices'] ?? [];
    }

    /*
    |--------------------------------------------------------------------------
    | Transmisiones
    |--------------------------------------------------------------------------
    */

    public function startStream(CameraStream $stream): array
    {
        $stream->loadMissing('camera.device.cloudAccount');

        $camera = $stream->camera;
        $device = $camera?->device;

        if (! $device || ! $device->isHikConnectConfigured()) {
            throw new RuntimeException(
                'El dispositivo no está configurado para Hik-Connect.'
            );
        }

        if (
            ! $stream->is_active
            || ! $camera->is_active
            || ! $device->is_active
        ) {
            throw new RuntimeException(
                'La transmisión está deshabilitada.'
            );
        }

        $account = $device->cloudAccount;

        $this->validateAccount($account);

        $response = $this->client()
            ->post('/streams/start', [
                'username' => $account->username,
                'password' => $account->password,
                'serial' => $device->serial_number,
                'channel' => $camera->channel,
                'stream_type' => $this->resolveStreamType($stream),
                'fps' => (int) ($stream->fps ?: 15),
            ])
            ->throw()
            ->json();

        $data = $response['stream'] ?? null;

        if (
            ! ($response['success'] ?? false)
            || ! $data
            || empty($data['path'])
        ) {
            throw new RuntimeException(
                'No se pudo iniciar la transmisión.'
            );
        }

        $stream->update([
            'mediamtx_path' => $data['path'],
            'last_checked_at' => now(),
            'last_error' => null,
        ]);

        return $data;
    }

    public function stopStream(CameraStream $stream): bool
    {
        $path = $this->resolvePath($stream);

        $response = $this->client()
            ->post('/streams/stop', [
                'path' => $path,
            ]);

        if ($response->status() === 404) {
            return true;
        }

        return (bool) $response
            ->throw()
            ->json('success', false);
    }

    public function streamStatus(CameraStream $stream): array
    {
        $path = $this->resolvePath($stream);

        $response = $this->client()
            ->get('/streams/' . rawurlencode($path));

        if ($response->status() === 404) {
            return [
                'path' => $path,
                'status' => 'stopped',
                'state' => 'stopped',
            ];
        }

        return $response
            ->throw()
            ->json('stream', []);
    }

    public function listStreams(): array
    {
        return $this->client()
            ->get('/streams')
            ->throw()
            ->json('streams', []);
    }

    /*
    |--------------------------------------------------------------------------
    | Métodos auxiliares
    |--------------------------------------------------------------------------
    */

    public function resolvePath(CameraStream $stream): string
    {
        $stream->loadMissing('camera.device');

        $camera = $stream->camera;
        $device = $camera?->device;

        if (! $device || blank($device->serial_number)) {
            throw new RuntimeException(
                'El dispositivo no tiene número de serie.'
            );
        }

        return sprintf(
            'hik-%s-%d-%d',
            $device->serial_number,
            $camera->channel,
            $this->resolveStreamType($stream)
        );
    }

    protected function resolveStreamType(CameraStream $stream): int
    {
        return match ($stream->type) {
            CameraStream::TYPE_MAIN => 1,
            CameraStream::TYPE_SUB => 2,
            default => throw new RuntimeException(
                'Tipo de stream no compatible con Hik-Connect.'
            ),
        };
    }

    protected function validateAccount(CloudAccount $account): void
    {
        if (! $account->is_active) {
            throw new RuntimeException(
                'La cuenta cloud está deshabilitada.'
            );
        }

        if (! $account->isHikConnect()) {
            throw new RuntimeException(
                'La cuenta no pertenece a Hik-Connect.'
            );
        }

        if (! $account->hasCredentials()) {
            throw new RuntimeException(
                'La cuenta no tiene credenciales configuradas.'
            );
        }
    }
}
