<?php

namespace App\Services\P2p;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\CloudAccount;
use App\Models\Device;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HikConnectImportService
{
    public function __construct(
        private HikConnectService $hikConnect
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Consultar dispositivos disponibles
    |--------------------------------------------------------------------------
    */

    public function listDevices(CloudAccount $account): array
    {
        return $this->hikConnect->listDevices($account);
    }

    /*
    |--------------------------------------------------------------------------
    | Importar dispositivo y cámaras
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
        | Consultar información desde Hik-Connect
        |--------------------------------------------------------------------------
        */

        $devices = $this->listDevices($account);

        $remoteDevice = collect($devices)
            ->firstWhere('serial', $serial);

        if (! $remoteDevice) {
            throw ValidationException::withMessages([
                'serialNumber' =>
                'El dispositivo no pertenece a la cuenta Hik-Connect.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Validar canales seleccionados
        |--------------------------------------------------------------------------
        */

        $selectedChannels = array_map(
            'intval',
            $selectedChannels
        );

        $availableChannels = collect(
            $remoteDevice['channels'] ?? []
        )->filter(
            fn($channel) =>
            isset($channel['channel']) &&
                (int) $channel['channel'] >= 1 &&
                (int) $channel['channel'] <= 256
        );

        $channels = $availableChannels
            ->filter(
                fn($channel) => in_array(
                    (int) $channel['channel'],
                    $selectedChannels,
                    true
                )
            )
            ->unique('channel')
            ->values();

        if ($channels->isEmpty()) {
            throw ValidationException::withMessages([
                'selectedChannels' =>
                'Seleccioná al menos una cámara disponible.',
            ]);
        }

        if (
            ($data['type'] ?? null) === Device::TYPE_IP_CAMERA &&
            $availableChannels->count() > 1
        ) {
            throw ValidationException::withMessages([
                'type' =>
                'Seleccioná DVR o NVR para un equipo multicanal.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Crear dispositivo
        |--------------------------------------------------------------------------
        */

        return DB::transaction(function () use (
            $site,
            $account,
            $serial,
            $data,
            $channels,
            $availableChannels,
            $remoteDevice
        ) {

            // Evitar importar el mismo equipo dos veces.
            $existing = Device::withTrashed()
                ->where('brand', Device::BRAND_HIKVISION)
                ->where('serial_number', $serial)
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'serialNumber' =>
                    'Este dispositivo ya está registrado en Atalaya.',
                ]);
            }

            $device = $site->devices()->create([
                'cloud_account_id' => $account->id,

                'name' => $data['name']
                    ?: $remoteDevice['name']
                    ?: $serial,

                'type' => $data['type'],

                'brand' => Device::BRAND_HIKVISION,

                'model' => $data['model'] ?? null,

                'serial_number' => $serial,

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
            ]);

            /*
            |--------------------------------------------------------------------------
            | Crear cámaras
            |--------------------------------------------------------------------------
            */

            foreach ($channels as $remoteChannel) {

                $channel = (int) $remoteChannel['channel'];

                $camera = $device->cameras()->create([
                    'name' => $remoteChannel['name']
                        ?: "Canal {$channel}",

                    'channel' => $channel,

                    'sort_order' => $channel,

                    'status' => Camera::STATUS_UNKNOWN,

                    'is_active' => true,

                    'has_audio' => false,
                ]);

                /*
                |--------------------------------------------------------------------------
                | Crear stream principal y secundario
                |--------------------------------------------------------------------------
                */

                $this->createStream(
                    $camera,
                    $serial,
                    CameraStream::TYPE_MAIN,
                    1
                );

                $this->createStream(
                    $camera,
                    $serial,
                    CameraStream::TYPE_SUB,
                    2
                );
            }

            return $device;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Crear stream Hik-Connect
    |--------------------------------------------------------------------------
    */

    protected function createStream(
        Camera $camera,
        string $serial,
        string $type,
        int $streamType
    ): CameraStream {

        $isMain = $type === CameraStream::TYPE_MAIN;

        return $camera->streams()->create([
            'name' => $isMain
                ? 'Stream principal'
                : 'Stream secundario',

            'type' => $type,

            'protocol' => CameraStream::PROTOCOL_RTSP,

            'transport' => 'tcp',

            'stream_path' => null,

            'custom_url' => null,

            'mediamtx_path' => sprintf(
                'hik-%s-%d-%d',
                $serial,
                $camera->channel,
                $streamType
            ),

            'video_codec' => null,

            'audio_codec' => null,

            'has_audio' => false,

            'is_default_live' => ! $isMain,

            'is_default_recording' => $isMain,

            'status' => CameraStream::STATUS_UNKNOWN,

            'is_active' => true,
        ]);
    }
}
