<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Models\Device;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CameraService
{
    public function __construct(
        private RtspUrlService $rtspUrlService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Crear cámara
    |--------------------------------------------------------------------------
    */

    public function create(
        Device $device,
        array $data
    ): Camera {
        return DB::transaction(function () use ($device, $data) {

            $channel = (int) ($data['channel'] ?? 1);

            if ($channel < 1) {
                throw ValidationException::withMessages([
                    'channel' => 'El canal debe ser mayor a cero.',
                ]);
            }

            $exists = Camera::withTrashed()
                ->where('device_id', $device->id)
                ->where('channel', $channel)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'channel' => 'Este canal ya está registrado.',
                ]);
            }

            $camera = $device->cameras()->create([
                'name' => $data['name'] ?? 'Cámara ' . $channel,
                'channel' => $channel,
                'description' => $data['description'] ?? null,
                'location' => $data['location'] ?? null,

                'has_audio' => $data['has_audio'] ?? false,
                'supports_ptz' => $data['supports_ptz'] ?? false,

                'supports_motion_detection' =>
                $data['supports_motion_detection'] ?? false,

                'supports_person_detection' =>
                $data['supports_person_detection'] ?? false,

                'supports_vehicle_detection' =>
                $data['supports_vehicle_detection'] ?? false,

                'sort_order' => $data['sort_order'] ?? $channel,
                'status' => Camera::STATUS_UNKNOWN,
                'is_active' => $data['is_active'] ?? true,
                'settings' => $data['settings'] ?? null,
            ]);

            $this->createDefaultStreams($camera);

            return $camera->load('streams');
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Crear streams predeterminados
    |--------------------------------------------------------------------------
    */

    public function createDefaultStreams(Camera $camera): Collection
    {
        return DB::transaction(function () use ($camera) {

            $streams = collect();

            $types = [
                CameraStream::TYPE_MAIN,
                CameraStream::TYPE_SUB,
            ];

            foreach ($types as $type) {

                $stream = CameraStream::withTrashed()
                    ->where('camera_id', $camera->id)
                    ->where('type', $type)
                    ->first();

                if ($stream) {

                    if ($stream->trashed()) {
                        $stream->restore();
                    }

                    $streams->push($stream);

                    continue;
                }

                $isMain = $type === CameraStream::TYPE_MAIN;

                $stream = $camera->streams()->create([
                    'name' => $isMain
                        ? 'Stream principal'
                        : 'Stream secundario',

                    'type' => $type,

                    'protocol' => CameraStream::PROTOCOL_RTSP,

                    'stream_path' => $this->rtspUrlService
                        ->generatePath($camera, $type),

                    'transport' => CameraStream::TRANSPORT_TCP,

                    'has_audio' => $camera->has_audio,

                    'is_default_live' => ! $isMain,

                    'is_default_recording' => $isMain,

                    'mediamtx_path' => $this->generateMediaMtxPath(
                        $camera,
                        $type
                    ),

                    'status' => CameraStream::STATUS_UNKNOWN,

                    'is_active' => true,
                ]);

                $streams->push($stream);
            }

            return $streams;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Generar identificador MediaMTX
    |--------------------------------------------------------------------------
    */

    public function generateMediaMtxPath(
        Camera $camera,
        string $type
    ): string {
        return sprintf(
            'site-%d-device-%d-camera-%d-%s',
            $camera->device->site_id,
            $camera->device_id,
            $camera->id,
            $type
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Generar cámaras por canales
    |--------------------------------------------------------------------------
    */

    public function generateChannels(
        Device $device,
        int $channels
    ): Collection {
        if ($channels < 1 || $channels > 65535) {
            throw ValidationException::withMessages([
                'channels' => 'Cantidad de canales inválida.',
            ]);
        }

        return DB::transaction(function () use ($device, $channels) {

            $cameras = collect();

            for ($channel = 1; $channel <= $channels; $channel++) {

                $camera = Camera::withTrashed()
                    ->where('device_id', $device->id)
                    ->where('channel', $channel)
                    ->first();

                if ($camera) {

                    if (! $camera->trashed()) {
                        $cameras->push($camera);
                    }

                    continue;
                }

                $camera = $this->create($device, [
                    'name' => 'Cámara ' . $channel,
                    'channel' => $channel,
                    'sort_order' => $channel,
                ]);

                $cameras->push($camera);
            }

            return $cameras;
        });
    }
}
