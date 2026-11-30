<?php

namespace App\Services\Cameras;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\P2p\P2pManager;
use InvalidArgumentException;
use RuntimeException;

class RtspUrlService
{
    public function __construct(
        private P2pManager $p2pManager
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Generar ruta del stream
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
    | Construir URL RTSP
    |--------------------------------------------------------------------------
    */

    public function build(CameraStream $stream): string
    {
        $stream->loadMissing('camera.device');

        $camera = $stream->camera;
        $device = $camera?->device;

        if (! $camera || ! $device) {
            throw new RuntimeException(
                'El stream no tiene un dispositivo asociado.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Conexión P2P
        |--------------------------------------------------------------------------
        */

        if ($device->usesP2p()) {

            if (! config('p2p.enabled')) {
                throw new RuntimeException(
                    'El servicio P2P está deshabilitado.'
                );
            }

            if (! $this->p2pManager->supports($device)) {
                throw new RuntimeException(
                    'El dispositivo no es compatible con P2P.'
                );
            }

            if (! $device->isP2pConnected()) {
                throw new RuntimeException(
                    'El dispositivo P2P no está conectado.'
                );
            }

            return $this->p2pManager->getRtspUrl(
                $device,
                $camera->channel,
                $stream->type
            );
        }

        /*
        |--------------------------------------------------------------------------
        | URL personalizada
        |--------------------------------------------------------------------------
        */

        if ($stream->hasCustomUrl()) {
            return $stream->custom_url;
        }

        /*
        |--------------------------------------------------------------------------
        | Conexión directa o VPN
        |--------------------------------------------------------------------------
        */

        $host = $device->host ?: $device->local_ip;

        $port = $device->rtsp_port ?: 554;

        if (blank($host)) {
            throw new InvalidArgumentException(
                'El dispositivo no tiene una dirección configurada.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Autenticación
        |--------------------------------------------------------------------------
        */

        $auth = '';

        if (filled($device->username)) {

            $auth = rawurlencode($device->username)
                . ':'
                . rawurlencode((string) $device->password)
                . '@';
        }

        /*
        |--------------------------------------------------------------------------
        | Ruta del stream
        |--------------------------------------------------------------------------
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
