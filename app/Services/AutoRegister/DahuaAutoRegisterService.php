<?php

namespace App\Services\AutoRegister;

use App\Models\CameraStream;
use App\Models\Device;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DahuaAutoRegisterService
{
    protected function client(): PendingRequest
    {
        return Http::baseUrl(
            config(
                'services.dahua_auto_register.api_url',
                'http://127.0.0.1:8096'
            )
        )
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    public function health(): array
    {
        return $this->client()
            ->get('/health')
            ->throw()
            ->json();
    }

    public function registerDevice(Device $device): array
    {
        if (! $device->is_active) {
            throw new RuntimeException(
                'El dispositivo está desactivado.'
            );
        }

        if (! $device->isAutoRegisterConfigured()) {
            throw new RuntimeException(
                'El dispositivo no tiene configurado el Registro activo.'
            );
        }

        return $this->client()
            ->post('/devices/register', [
                'device_id' => $device->id,
                'registration_id' => $device->auto_register_id,
                'username' => $device->username,
                'password' => $device->password,
                'channels_count' => $device->channels_count,
            ])
            ->throw()
            ->json();
    }

    public function listDevices(): array
    {
        return $this->client()
            ->get('/devices')
            ->throw()
            ->json();
    }

    public function deviceStatus(Device $device): array
    {
        return $this->client()
            ->get("/devices/{$device->id}")
            ->throw()
            ->json();
    }

    public function resolvePath(CameraStream $stream): string
    {
        $stream->loadMissing('camera.device');

        if (filled($stream->mediamtx_path)) {
            return $stream->mediamtx_path;
        }

        return sprintf(
            'dahua-ar-%d-%d-%s',
            $stream->camera->device_id,
            $stream->camera->channel,
            $stream->type
        );
    }

    public function startStream(CameraStream $stream): array
    {
        $stream->loadMissing('camera.device');

        $camera = $stream->camera;
        $device = $camera->device;

        if (
            ! $device->is_active ||
            ! $camera->is_active ||
            ! $stream->is_active
        ) {
            throw new RuntimeException(
                'El dispositivo, cámara o stream está desactivado.'
            );
        }

        if (! $device->isAutoRegisterConfigured()) {
            throw new RuntimeException(
                'Registro activo no configurado.'
            );
        }

        $streamType = match ($stream->type) {
            'main' => 'main',
            'sub' => 'sub',
            default => throw new RuntimeException(
                'Tipo de stream no soportado.'
            ),
        };

        $path = $this->resolvePath($stream);

        $response = $this->client()
            ->post("/devices/{$device->id}/streams/start", [
                'channel' => (int) $camera->channel,
                'stream_type' => $streamType,
                'path' => $path,
            ])
            ->throw()
            ->json();

        $stream->update([
            'mediamtx_path' => $path,
            'last_checked_at' => now(),
            'last_error' => null,
        ]);

        return $response;
    }

    public function stopStream(CameraStream $stream): bool
    {
        $stream->loadMissing('camera.device');

        $device = $stream->camera?->device;

        if (! $device || blank($stream->mediamtx_path)) {
            return true;
        }

        $response = $this->client()
            ->post("/devices/{$device->id}/streams/stop", [
                'path' => $stream->mediamtx_path,
            ]);

        return $response->successful()
            || $response->status() === 404;
    }

    public function listStreams(Device $device): array
    {
        return $this->client()
            ->get("/devices/{$device->id}/streams")
            ->throw()
            ->json();
    }

    public function unregisterDevice(Device $device): bool
    {
        $response = $this->client()
            ->delete("/devices/{$device->id}");

        return $response->successful()
            || $response->status() === 404;
    }
}
