<?php

namespace App\Services\Recordings;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RecorderService
{
    /*
    |--------------------------------------------------------------------------
    | Cliente HTTP
    |--------------------------------------------------------------------------
    */

    protected function client(): PendingRequest
    {
        $url = config('services.recorder.url');
        $token = config('services.recorder.token');

        if (blank($url) || blank($token)) {

            throw new RuntimeException(
                'Atalaya Recorder no está configurado.'
            );
        }

        return Http::baseUrl(
            rtrim($url, '/')
        )
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(2)
            ->timeout(5);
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

    public function isAvailable(): bool
    {
        try {

            $health = $this->health();

            return ($health['status'] ?? null) === 'online'
                && ($health['capacity']['accepting'] ?? false);
        } catch (\Exception) {

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Solicitar captura
    |--------------------------------------------------------------------------
    |
    | El servicio responde inmediatamente.
    | No esperamos a que finalice FFmpeg.
    |
    */

    public function start(
        string $recordingId,
        string $streamPath,
        string $outputPath,
        int $duration = 15,
        bool $recordAudio = false,
        bool $waitForPublisher = false
    ): array {

        $response = $this->client()
            ->post('/recordings/start', [

                'recording_id' => $recordingId,

                'stream_path' => $streamPath,

                'output_path' => $outputPath,

                'duration' => $duration,

                'record_audio' => $recordAudio,

                'wait_for_publisher' => $waitForPublisher,

            ]);

        /*
        |--------------------------------------------------------------------------
        | Capacidad agotada
        |--------------------------------------------------------------------------
        */

        if ($response->status() === 503) {

            throw new RuntimeException(
                'El motor de grabaciones no tiene capacidad disponible.',
                503
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Conflicto de grabación
        |--------------------------------------------------------------------------
        */

        if ($response->status() === 409) {

            throw new RuntimeException(
                'La transmisión ya tiene una grabación activa.',
                409
            );
        }

        $data = $response
            ->throw()
            ->json();

        if (
            ! ($data['success'] ?? false)
            || empty($data['recording'])
        ) {

            throw new RuntimeException(
                'El motor no aceptó la solicitud de grabación.'
            );
        }

        return $data['recording'];
    }

    /*
    |--------------------------------------------------------------------------
    | Consultar grabación
    |--------------------------------------------------------------------------
    */

    public function status(
        string $recordingId
    ): ?array {

        $response = $this->client()
            ->get(
                '/recordings/' . rawurlencode($recordingId)
            );

        if ($response->notFound()) {

            return null;
        }

        return $response
            ->throw()
            ->json('recording');
    }

    /*
    |--------------------------------------------------------------------------
    | Listar grabaciones activas
    |--------------------------------------------------------------------------
    */

    public function listActive(): array
    {
        return $this->client()
            ->get('/recordings')
            ->throw()
            ->json('recordings', []);
    }

    /*
    |--------------------------------------------------------------------------
    | Detener grabación
    |--------------------------------------------------------------------------
    */

    public function stop(
        string $recordingId
    ): bool {

        $response = $this->client()
            ->post(
                '/recordings/'
                    . rawurlencode($recordingId)
                    . '/stop'
            );

        if ($response->notFound()) {

            return false;
        }

        return (bool) $response
            ->throw()
            ->json('success', false);
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas y capacidad
    |--------------------------------------------------------------------------
    */

    public function stats(): array
    {
        return $this->client()
            ->get('/stats')
            ->throw()
            ->json('stats', []);
    }

    public function availableSlots(): int
    {
        return (int) (
            $this->stats()['available_slots'] ?? 0
        );
    }
}
