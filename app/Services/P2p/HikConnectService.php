<?php

namespace App\Services\P2p;

use App\Models\CloudAccount;
use App\Models\CameraStream;
use App\Models\Recording;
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

    /*
    |--------------------------------------------------------------------------
    | Captura directa HikConnect
    |--------------------------------------------------------------------------
    |
    | Solicita la grabación antes de establecer la conexión P2P.
    | Permite conservar el primer IDR recibido desde el dispositivo.
    |
    | No espera la finalización de la captura.
    |
    */

    public function startRecording(
        CameraStream $stream,
        Recording $recording,
        int $duration
    ): array {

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

        if (
            (int) $recording->camera_id !== (int) $camera->id
            || (int) $recording->camera_stream_id !== (int) $stream->id
        ) {

            throw new RuntimeException(
                'La grabación no corresponde a la transmisión.'
            );
        }

        if ($duration < 1 || $duration > 300) {

            throw new RuntimeException(
                'La duración de grabación no es válida.'
            );
        }

        if (blank($recording->uuid)) {

            throw new RuntimeException(
                'La grabación no tiene UUID.'
            );
        }

        $account = $device->cloudAccount;

        if (! $account) {

            throw new RuntimeException(
                'El dispositivo no tiene una cuenta Hik-Connect.'
            );
        }

        $this->validateAccount($account);

        /*
        |--------------------------------------------------------------------------
        | Adaptar ruta al almacenamiento de HikConnect
        |--------------------------------------------------------------------------
        |
        | Laravel:
        | recordings/site_3/camera_13/video.mp4
        |
        | HikConnect:
        | site_3/camera_13/video.mp4
        |
        */

        $path = (string) $recording->file_path;

        if (! str_starts_with($path, 'recordings/')) {

            throw new RuntimeException(
                'La ruta de grabación no es válida.'
            );
        }

        $outputPath = substr(
            $path,
            strlen('recordings/')
        );

        if (
            blank($outputPath)
            || str_starts_with($outputPath, '/')
            || str_contains($outputPath, '\\')
            || in_array('..', explode('/', $outputPath), true)
            || ! str_ends_with(strtolower($outputPath), '.mp4')
        ) {

            throw new RuntimeException(
                'La ruta de captura directa no es válida.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Solicitar captura directa
        |--------------------------------------------------------------------------
        */

        $response = $this->client()
            ->connectTimeout(2)
            ->timeout(5)
            ->post('/recordings/start', [

                'username' => $account->username,

                'password' => $account->password,

                'serial' => $device->serial_number,

                'channel' => $camera->channel,

                'stream_type' =>
                $this->resolveStreamType($stream),

                'fps' => (int) ($stream->fps ?: 15),

                'recording_id' => $recording->uuid,

                'output_path' => $outputPath,

                'duration' => $duration,

            ]);

        /*
        |--------------------------------------------------------------------------
        | Transmisión existente
        |--------------------------------------------------------------------------
        */

        if ($response->status() === 409) {

            throw new RuntimeException(
                'La transmisión HikConnect ya está activa.',
                409
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validar aceptación
        |--------------------------------------------------------------------------
        */

        $data = $response
            ->throw()
            ->json();

        if (
            ! ($data['success'] ?? false)
            || ($data['recording_id'] ?? null) !== $recording->uuid
            || empty($data['stream']['path'])
        ) {

            throw new RuntimeException(
                'HikConnect no aceptó la solicitud de grabación.'
            );
        }

        $stream->update([

            'mediamtx_path' =>
            $data['stream']['path'],

            'last_checked_at' => now(),

            'last_error' => null,

        ]);

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | Detener transmisión
    |--------------------------------------------------------------------------
    */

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
