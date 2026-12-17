<?php

namespace App\Services\AutoRegister;

use App\Models\CameraStream;
use App\Models\Device;
use Carbon\CarbonInterface;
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

    // ==========================================
    // ESTADO DEL SERVICIO
    // ==========================================

    public function health(): array
    {
        return $this->client()
            ->get('/health')
            ->throw()
            ->json();
    }

    // ==========================================
    // REGISTRAR DISPOSITIVO
    // ==========================================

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

    // ==========================================
    // LISTAR DISPOSITIVOS
    // ==========================================

    public function listDevices(): array
    {
        return $this->client()
            ->get('/devices')
            ->throw()
            ->json();
    }

    // ==========================================
    // ESTADO DEL DISPOSITIVO
    // ==========================================

    public function deviceStatus(Device $device): array
    {
        return $this->client()
            ->get("/devices/{$device->id}")
            ->throw()
            ->json();
    }

    // ==========================================
    // RESOLVER PATH MEDIAMTX
    // ==========================================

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

    // ==========================================
    // INICIAR STREAM
    // ==========================================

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

    // ==========================================
    // DETENER STREAM
    // ==========================================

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

    // ==========================================
    // LISTAR STREAMS
    // ==========================================

    public function listStreams(Device $device): array
    {
        return $this->client()
            ->get("/devices/{$device->id}/streams")
            ->throw()
            ->json();
    }

    // ==========================================
    // VALIDAR SOLICITUD DE GRABACION
    // ==========================================

    protected function validateRecordingRequest(
        Device $device,
        int $channel,
        CarbonInterface $startTime,
        CarbonInterface $endTime,
        int $maxDuration
    ): void {
        if ($device->trashed()) {
            throw new RuntimeException(
                'El dispositivo fue eliminado.'
            );
        }

        if (! $device->is_active) {
            throw new RuntimeException(
                'El dispositivo está desactivado.'
            );
        }

        if ($device->brand !== 'dahua') {
            throw new RuntimeException(
                'El dispositivo no es Dahua.'
            );
        }

        if (! $device->isAutoRegisterConfigured()) {
            throw new RuntimeException(
                'Registro activo no configurado.'
            );
        }

        if (
            $channel < 1 ||
            $channel > (int) $device->channels_count
        ) {
            throw new RuntimeException(
                'El canal solicitado no es válido.'
            );
        }

        if ($endTime->lessThanOrEqualTo($startTime)) {
            throw new RuntimeException(
                'La fecha final debe ser posterior a la inicial.'
            );
        }

        $duration = $endTime->getTimestamp()
            - $startTime->getTimestamp();

        if ($duration > $maxDuration) {
            throw new RuntimeException(
                "El intervalo máximo permitido es de {$maxDuration} segundos."
            );
        }
    }

    // ==========================================
    // FORMATEAR FECHA LOCAL DEL DVR
    // ==========================================

    protected function formatRecordingTime(
        CarbonInterface $date
    ): string {
        return $date->copy()
            ->setTimezone(
                config(
                    'services.dahua_auto_register.timezone',
                    'America/Argentina/Buenos_Aires'
                )
            )
            ->format('Y-m-d\TH:i:s');
    }

    // ==========================================
    // CONSULTAR GRABACIONES DEL DISCO
    // ==========================================

    public function queryRecordings(
        Device $device,
        int $channel,
        CarbonInterface $startTime,
        CarbonInterface $endTime
    ): array {
        $this->validateRecordingRequest(
            $device,
            $channel,
            $startTime,
            $endTime,
            86400
        );

        $response = $this->client()
            ->get("/devices/{$device->id}/recordings", [
                'channel' => $channel,
                'start_time' => $this->formatRecordingTime(
                    $startTime
                ),
                'end_time' => $this->formatRecordingTime(
                    $endTime
                ),
            ])
            ->throw()
            ->json();

        if (! ($response['success'] ?? false)) {
            throw new RuntimeException(
                $response['detail']
                    ?? 'No se pudieron consultar las grabaciones.'
            );
        }

        return $response;
    }

    // ==========================================
    // DESCARGAR GRABACION DEL DISCO EN MP4
    // ==========================================

    public function downloadRecording(
        Device $device,
        int $channel,
        CarbonInterface $startTime,
        CarbonInterface $endTime
    ): array {
        $this->validateRecordingRequest(
            $device,
            $channel,
            $startTime,
            $endTime,
            600
        );

        $response = $this->client()
            ->timeout(360)
            ->post(
                "/devices/{$device->id}/recordings/download",
                [
                    'channel' => $channel,
                    'start_time' => $this->formatRecordingTime(
                        $startTime
                    ),
                    'end_time' => $this->formatRecordingTime(
                        $endTime
                    ),
                ]
            )
            ->throw()
            ->json();

        if (! ($response['success'] ?? false)) {
            throw new RuntimeException(
                $response['detail']
                    ?? 'No se pudo descargar la grabación.'
            );
        }

        if (($response['format'] ?? null) !== 'mp4') {
            throw new RuntimeException(
                'El servicio no devolvió una grabación MP4.'
            );
        }

        if (blank($response['path'] ?? null)) {
            throw new RuntimeException(
                'El servicio no devolvió la ruta de la grabación.'
            );
        }

        if ((int) ($response['size_bytes'] ?? 0) <= 0) {
            throw new RuntimeException(
                'La grabación descargada está vacía.'
            );
        }

        if ((float) ($response['duration'] ?? 0) <= 0) {
            throw new RuntimeException(
                'La grabación no tiene una duración válida.'
            );
        }

        return $response;
    }

    // ==========================================
    // ELIMINAR REGISTRO DEL DISPOSITIVO
    // ==========================================

    public function unregisterDevice(Device $device): bool
    {
        $response = $this->client()
            ->delete("/devices/{$device->id}");

        return $response->successful()
            || $response->status() === 404;
    }
}
