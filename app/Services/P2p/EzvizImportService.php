<?php

namespace App\Services\P2p;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\CloudAccount;
use App\Models\Device;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EzvizImportService
{
    public function __construct(
        private EzvizService $ezviz
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Consultar dispositivos disponibles
    |--------------------------------------------------------------------------
    */

    public function listDevices(CloudAccount $account): array
    {
        return $this->ezviz->listDevices($account);
    }

    /*
    |--------------------------------------------------------------------------
    | Importar o restaurar dispositivo y cámaras
    |--------------------------------------------------------------------------
    */

    public function import(
        Site $site,
        CloudAccount $account,
        string $serial,
        array $selectedChannels,
        array $data
    ): Device {

        /*
    |--------------------------------------------------------------------------
    | Validar cuenta EZVIZ
    |--------------------------------------------------------------------------
    */

        if (
            ! $account->exists
            || ! $account->isEzviz()
            || ! $account->is_active
            || ! $account->hasCredentials()
        ) {
            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'La cuenta EZVIZ no está configurada correctamente.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Consultar información desde EZVIZ
    |--------------------------------------------------------------------------
    */

        $devices = $this->listDevices($account);

        $remoteDevice = collect($devices)
            ->firstWhere('serial', $serial);

        if (! $remoteDevice) {
            throw ValidationException::withMessages([
                'serialNumber' =>
                'El dispositivo no pertenece a la cuenta EZVIZ.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Validar canales seleccionados
    |--------------------------------------------------------------------------
    */

        $selectedChannels = array_values(
            array_unique(
                array_map('intval', $selectedChannels)
            )
        );

        $availableChannels = collect(
            $remoteDevice['channels'] ?? []
        )->filter(
            fn($channel) =>
            isset($channel['channel'])
                && (int) $channel['channel'] >= 1
                && (int) $channel['channel'] <= 256
        )->unique(
            fn($channel) => (int) $channel['channel']
        )->values();

        $channels = $availableChannels
            ->filter(
                fn($channel) => in_array(
                    (int) $channel['channel'],
                    $selectedChannels,
                    true
                )
            )
            ->values();

        if ($channels->isEmpty()) {
            throw ValidationException::withMessages([
                'selectedChannels' =>
                'Seleccioná al menos una cámara disponible.',
            ]);
        }

        if ($channels->count() !== count($selectedChannels)) {
            throw ValidationException::withMessages([
                'selectedChannels' =>
                'Uno o más canales seleccionados no están disponibles.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Validar tipo de dispositivo
    |--------------------------------------------------------------------------
    */

        $type = $data['type'] ?? Device::TYPE_IP_CAMERA;

        if (! in_array($type, [
            Device::TYPE_IP_CAMERA,
            Device::TYPE_DVR,
            Device::TYPE_NVR,
        ], true)) {
            throw ValidationException::withMessages([
                'type' =>
                'El tipo de dispositivo no es válido.',
            ]);
        }

        if (
            $type === Device::TYPE_IP_CAMERA
            && $availableChannels->count() > 1
        ) {
            throw ValidationException::withMessages([
                'type' =>
                'Seleccioná DVR o NVR para un equipo multicanal.',
            ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Crear o restaurar dispositivo
    |--------------------------------------------------------------------------
    */

        return DB::transaction(function () use (
            $site,
            $account,
            $serial,
            $data,
            $type,
            $channels,
            $availableChannels,
            $remoteDevice
        ) {

            /*
        |--------------------------------------------------------------------------
        | Evitar dispositivos duplicados
        |--------------------------------------------------------------------------
        |
        | Buscar solamente dispositivos que no estén eliminados.
        | No importa a qué instalación pertenecen.
        |
        */

            $activeDevice = Device::query()
                ->where('brand', Device::BRAND_EZVIZ)
                ->where('serial_number', $serial)
                ->lockForUpdate()
                ->first();

            if ($activeDevice) {
                throw ValidationException::withMessages([
                    'serialNumber' =>
                    'Este dispositivo EZVIZ ya está registrado en Atalaya.',
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | Buscar dispositivo eliminado en la misma instalación
        |--------------------------------------------------------------------------
        |
        | Si existe un registro eliminado en esta instalación,
        | se restaura conservando su historial.
        |
        | Si pertenece a otra instalación, se crea uno nuevo
        | sin modificar los registros anteriores.
        |
        */

            $existing = Device::onlyTrashed()
                ->where('brand', Device::BRAND_EZVIZ)
                ->where('serial_number', $serial)
                ->where('site_id', $site->id)
                ->orderByDesc('deleted_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            /*
        |--------------------------------------------------------------------------
        | Datos del dispositivo
        |--------------------------------------------------------------------------
        */

            $attributes = [
                'cloud_account_id' => $account->id,

                'name' => ($data['name'] ?? null)
                    ?: ($remoteDevice['name'] ?? null)
                    ?: $serial,

                'type' => $type,

                'brand' => Device::BRAND_EZVIZ,

                'model' => ($data['model'] ?? null)
                    ?: ($remoteDevice['model'] ?? null),

                'serial_number' => $serial,

                'firmware_version' =>
                $remoteDevice['firmware_version'] ?? null,

                'connection_type' => Device::CONNECTION_P2P,

                'gateway_id' => null,

                'host' => null,

                'local_ip' => null,

                'rtsp_port' => 554,

                'http_port' => 80,

                'channels_count' => (int) $availableChannels
                    ->max('channel'),

                'status' => Device::STATUS_UNKNOWN,

                'p2p_status' => Device::P2P_DISCONNECTED,

                'p2p_desired_connected' => false,

                'is_active' => $data['is_active'] ?? true,

                'notes' => $data['notes'] ?? null,

                'last_error' => null,

                'last_seen_at' => null,

                'last_checked_at' => null,
            ];

            /*
        |--------------------------------------------------------------------------
        | Restaurar o crear dispositivo
        |--------------------------------------------------------------------------
        */

            if ($existing) {

                $device = $existing;

                $device->fill($attributes);

                $device->restore();
            } else {

                $device = $site->devices()->create(
                    $attributes
                );
            }

            /*
        |--------------------------------------------------------------------------
        | Crear o restaurar cámaras seleccionadas
        |--------------------------------------------------------------------------
        */

            foreach ($channels as $remoteChannel) {

                $channel = (int) $remoteChannel['channel'];

                $camera = $this->restoreOrCreateCamera(
                    $device,
                    $channel,
                    $remoteChannel
                );

                /*
            |--------------------------------------------------------------------------
            | Stream principal
            |--------------------------------------------------------------------------
            */

                $this->createStream(
                    $camera,
                    CameraStream::TYPE_MAIN
                );

                /*
            |--------------------------------------------------------------------------
            | Stream secundario
            |--------------------------------------------------------------------------
            */

                $this->createStream(
                    $camera,
                    CameraStream::TYPE_SUB
                );
            }

            return $device;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Crear o restaurar cámara
    |--------------------------------------------------------------------------
    */

    protected function restoreOrCreateCamera(
        Device $device,
        int $channel,
        array $remoteChannel
    ): Camera {

        $camera = $device->cameras()
            ->withTrashed()
            ->where('channel', $channel)
            ->lockForUpdate()
            ->first();

        $attributes = [
            'name' => ($remoteChannel['name'] ?? null)
                ?: "Canal {$channel}",

            'channel' => $channel,

            'sort_order' => $channel,

            'status' => Camera::STATUS_UNKNOWN,

            'is_active' => true,

            'last_error' => null,
        ];

        if ($camera) {

            $camera->fill($attributes);

            if ($camera->trashed()) {

                $camera->restore();
            } else {

                $camera->save();
            }
        } else {

            $camera = $device->cameras()->create([
                ...$attributes,
                'has_audio' => false,
            ]);
        }

        $camera->setRelation('device', $device);

        return $camera;
    }

    /*
    |--------------------------------------------------------------------------
    | Crear o restaurar stream EZVIZ
    |--------------------------------------------------------------------------
    */

    protected function createStream(
        Camera $camera,
        string $type
    ): CameraStream {

        $isMain = $type === CameraStream::TYPE_MAIN;

        $stream = $camera->streams()
            ->withTrashed()
            ->where('type', $type)
            ->lockForUpdate()
            ->first();

        $attributes = [
            'name' => $isMain
                ? 'Stream principal'
                : 'Stream secundario',

            'type' => $type,

            'protocol' => CameraStream::PROTOCOL_RTSP,

            'transport' => 'tcp',

            'stream_path' => null,

            'custom_url' => null,

            'is_default_live' => ! $isMain,

            'is_default_recording' => $isMain,

            'status' => CameraStream::STATUS_UNKNOWN,

            'is_active' => true,

            'last_error' => null,
        ];

        if ($stream) {

            $stream->fill($attributes);
        } else {

            $stream = $camera->streams()->make([
                ...$attributes,
                'video_codec' => null,
                'audio_codec' => null,
                'has_audio' => false,
            ]);
        }

        $stream->setRelation('camera', $camera);

        $stream->mediamtx_path = $this->ezviz
            ->resolvePath($stream);

        if ($stream->exists && $stream->trashed()) {

            $stream->restore();
        } else {

            $stream->save();
        }

        return $stream;
    }
}
