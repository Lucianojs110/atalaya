<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use InvalidArgumentException;

class RtspUrlService
{
    /*
    |--------------------------------------------------------------------------
    | Generate stream path
    |--------------------------------------------------------------------------
    */

    public function generatePath(
        Camera $camera,
        string $type
    ): string {
        $brand = strtolower(
            trim((string) $camera->device->brand)
        );

        return match ($brand) {
            'hikvision', 'ezviz' => $this->hikvisionPath(
                $camera->channel,
                $type
            ),

            'dahua' => $this->dahuaPath(
                $camera->channel,
                $type
            ),

            default => throw new InvalidArgumentException(
                'La marca requiere una ruta RTSP personalizada.'
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Hikvision / Ezviz
    |--------------------------------------------------------------------------
    */

    protected function hikvisionPath(
        int $channel,
        string $type
    ): string {
        $stream = match ($type) {
            CameraStream::TYPE_MAIN => '01',
            CameraStream::TYPE_SUB => '02',
            CameraStream::TYPE_THIRD => '03',

            default => throw new InvalidArgumentException(
                'Tipo de stream no soportado.'
            ),
        };

        return '/Streaming/Channels/' . $channel . $stream;
    }

    /*
    |--------------------------------------------------------------------------
    | Dahua
    |--------------------------------------------------------------------------
    */

    protected function dahuaPath(
        int $channel,
        string $type
    ): string {
        $subtype = match ($type) {
            CameraStream::TYPE_MAIN => 0,
            CameraStream::TYPE_SUB => 1,
            CameraStream::TYPE_THIRD => 2,

            default => throw new InvalidArgumentException(
                'Tipo de stream no soportado.'
            ),
        };

        return '/cam/realmonitor?channel='
            . $channel
            . '&subtype='
            . $subtype;
    }

    /*
    |--------------------------------------------------------------------------
    | Build RTSP URL
    |--------------------------------------------------------------------------
    */

    public function build(CameraStream $stream): string
    {
        if ($stream->hasCustomUrl()) {
            return $stream->custom_url;
        }

        $camera = $stream->camera;
        $device = $camera->device;

        $host = $device->host ?: $device->local_ip;
        $port = $device->rtsp_port ?: 554;

        if (blank($host)) {
            throw new InvalidArgumentException(
                'El dispositivo no tiene una dirección configurada.'
            );
        }

        /*
         * Authentication
         */

        $auth = '';

        if (filled($device->username)) {
            $auth = rawurlencode($device->username)
                . ':'
                . rawurlencode((string) $device->password)
                . '@';
        }

        /*
         * Stream path
         */

        $path = $stream->stream_path
            ?: $this->generatePath(
                $camera,
                $stream->type
            );

        $protocol = $stream->protocol
            ?: CameraStream::PROTOCOL_RTSP;

        return $protocol
            . '://'
            . $auth
            . $host
            . ':'
            . $port
            . '/'
            . ltrim($path, '/');
    }
}
