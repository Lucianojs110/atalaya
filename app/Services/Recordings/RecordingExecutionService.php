<?php

namespace App\Services\Recordings;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\Cameras\CameraStreamService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class RecordingExecutionService
{
    public function __construct(
        protected CameraStreamService $streamService,
        protected RecordingStorageService $storageService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Ejecutar grabación
    |--------------------------------------------------------------------------
    */

    public function record(
        CameraStream $stream,
        string $path,
        int $duration = 30,
        bool $recordAudio = false
    ): array {

        $process = null;

        $absolutePath = null;

        $startedAt = null;

        $interrupted = false;

        try {

            $stream->refresh();

            $camera = $stream->camera()->firstOrFail();

            $this->validateCamera($camera, $stream);

            if ($duration <= 0) {
                throw new RuntimeException(
                    'La duración de grabación no es válida.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Preparar almacenamiento local
            |--------------------------------------------------------------------------
            */

            $absolutePath = $this->storageService
                ->prepareLocalPath($path);

            if (file_exists($absolutePath)) {
                throw new RuntimeException(
                    'Ya existe un archivo para esta grabación.'
                );
            }

            $this->validateAvailableSpace(
                dirname($absolutePath)
            );

            /*
            |--------------------------------------------------------------------------
            | Iniciar transmisión
            |--------------------------------------------------------------------------
            */

            if (! $this->streamService->startLive($stream)) {

                throw new RuntimeException(
                    'No se pudo iniciar la transmisión.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Esperar transmisión P2P
            |--------------------------------------------------------------------------
            */

            $device = $camera->device;

            if (
                $device?->connection_type === 'p2p'
                && in_array(
                    $device->brand,
                    ['ezviz', 'hikvision'],
                    true
                )
            ) {
                $this->waitUntilReady(
                    $camera,
                    $stream
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar privacidad nuevamente
            |--------------------------------------------------------------------------
            */

            $camera->refresh();

            $this->validateCamera($camera, $stream);

            /*
            |--------------------------------------------------------------------------
            | Construir comando FFmpeg
            |--------------------------------------------------------------------------
            */

            $rtspUrl = $this->buildRtspUrl($stream);

            $command = $this->buildCommand(
                $rtspUrl,
                $absolutePath,
                $duration,
                $recordAudio
            );

            $process = new Process($command);

            $process->setTimeout(
                max(
                    $duration + 60,
                    (int) config(
                        'recordings.event.process_timeout',
                        180
                    )
                )
            );

            $process->setIdleTimeout(null);

            /*
            |--------------------------------------------------------------------------
            | Iniciar grabación
            |--------------------------------------------------------------------------
            */

            $startedAt = now();

            Log::info('Iniciando grabación Atalaya', [
                'camera_id' => $camera->id,
                'stream_id' => $stream->id,
                'duration' => $duration,
                'path' => $path,
            ]);

            $process->start();

            /*
            |--------------------------------------------------------------------------
            | Supervisar grabación
            |--------------------------------------------------------------------------
            |
            | Comprobamos periódicamente si la cámara
            | continúa habilitada.
            |
            | Si el cliente activa privacidad,
            | solicitamos la finalización de FFmpeg.
            |
            */

            while ($process->isRunning()) {

                usleep(500000);

                $process->checkTimeout();

                if (! $this->isCameraOperational(
                    $camera->id
                )) {

                    $interrupted = true;

                    Log::info(
                        'Grabación interrumpida por desactivación',
                        [
                            'camera_id' => $camera->id,
                            'path' => $path,
                        ]
                    );

                    $process->stop(5, 2);

                    break;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar resultado de FFmpeg
            |--------------------------------------------------------------------------
            */

            if (
                ! $interrupted
                && ! $process->isSuccessful()
            ) {

                throw new RuntimeException(
                    'FFmpeg finalizó con error: '
                        . substr(
                            $process->getErrorOutput(),
                            -2000
                        )
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar archivo generado
            |--------------------------------------------------------------------------
            */

            if (
                ! is_file($absolutePath)
                || filesize($absolutePath) <= 0
            ) {

                throw new RuntimeException(
                    'No se generó un archivo de video válido.'
                );
            }

            $metadata = $this->probe($absolutePath);

            $endedAt = now();

            Log::info('Grabación Atalaya finalizada', [
                'camera_id' => $camera->id,
                'path' => $path,
                'size_bytes' => $metadata['size_bytes'],
                'duration_ms' => $metadata['duration_ms'],
                'interrupted' => $interrupted,
            ]);

            return [
                'success' => true,

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'started_at' => $startedAt,

                'ended_at' => $endedAt,

                'interrupted' => $interrupted,

                'duration_ms' =>
                $metadata['duration_ms'],

                'size_bytes' =>
                $metadata['size_bytes'],

                'video_codec' =>
                $metadata['video_codec'],

                'audio_codec' =>
                $metadata['audio_codec'],

                'width' =>
                $metadata['width'],

                'height' =>
                $metadata['height'],

                'fps' =>
                $metadata['fps'],

                'has_audio' =>
                $metadata['has_audio'],

                'error' => null,
            ];
        } catch (Throwable $exception) {

            if ($process?->isRunning()) {
                $process->stop(5, 2);
            }

            report($exception);

            /*
            |--------------------------------------------------------------------------
            | Conservar archivos ante errores
            |--------------------------------------------------------------------------
            |
            | No eliminamos automáticamente archivos
            | parciales. Posteriormente podremos evaluar
            | si son recuperables.
            |
            */

            return [
                'success' => false,

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'started_at' => $startedAt,

                'ended_at' => now(),

                'interrupted' => $interrupted,

                'error' => $exception->getMessage(),
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validar cámara y transmisión
    |--------------------------------------------------------------------------
    */

    protected function validateCamera(
        Camera $camera,
        CameraStream $stream
    ): void {

        if (! $this->isCameraOperational($camera->id)) {

            throw new RuntimeException(
                'La cámara está desactivada o no disponible.'
            );
        }

        if (
            ! $stream->is_active
            || (int) $stream->camera_id !== (int) $camera->id
        ) {

            throw new RuntimeException(
                'La transmisión no está disponible.'
            );
        }

        if (blank($stream->mediamtx_path)) {

            throw new RuntimeException(
                'La transmisión no tiene un path MediaMTX.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar estado operativo
    |--------------------------------------------------------------------------
    */

    protected function isCameraOperational(
        int $cameraId
    ): bool {

        return Camera::query()
            ->whereKey($cameraId)
            ->active()
            ->whereHas('device', function ($query) {

                $query->where('is_active', true)
                    ->whereHas('site', function ($query) {

                        $query->where('is_active', true);
                    });
            })
            ->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Esperar disponibilidad de transmisión
    |--------------------------------------------------------------------------
    */

    protected function waitUntilReady(
        Camera $camera,
        CameraStream $stream
    ): void {

        $timeout = (int) config(
            'recordings.event.stream_start_timeout',
            90
        );

        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {

            if (! $this->isCameraOperational(
                $camera->id
            )) {

                throw new RuntimeException(
                    'La cámara fue desactivada.'
                );
            }

            if ($this->streamService->isReady($stream)) {
                return;
            }

            usleep(500000);
        }

        throw new RuntimeException(
            'La transmisión no estuvo disponible dentro del tiempo esperado.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Construir URL RTSP
    |--------------------------------------------------------------------------
    */

    protected function buildRtspUrl(
        CameraStream $stream
    ): string {

        return rtrim(
            config(
                'mediamtx.rtsp_url',
                'rtsp://127.0.0.1:8554'
            ),
            '/'
        ) . '/' . rawurlencode(
            $stream->mediamtx_path
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Construir comando FFmpeg
    |--------------------------------------------------------------------------
    */

    protected function buildCommand(
        string $rtspUrl,
        string $outputPath,
        int $duration,
        bool $recordAudio
    ): array {

        $command = [

            config(
                'recordings.ffmpeg_path',
                'ffmpeg'
            ),

            '-hide_banner',

            '-loglevel',
            'warning',

            '-nostdin',

            '-n',

            '-rtsp_transport',
            'tcp',

            '-timeout',
            '15000000',

            '-i',
            $rtspUrl,

            '-t',
            (string) $duration,

            '-map',
            '0:v:0',

            '-c:v',
            'copy',
        ];

        if ($recordAudio) {

            $command = array_merge($command, [

                '-map',
                '0:a:0?',

                '-c:a',
                'aac',

                '-b:a',
                '64k',

                '-ar',
                '44100',

            ]);
        } else {

            $command[] = '-an';
        }

        return array_merge($command, [

            '-movflags',
            '+faststart',

            '-f',
            'mp4',

            $outputPath,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Verificar espacio disponible
    |--------------------------------------------------------------------------
    */

    protected function validateAvailableSpace(
        string $directory
    ): void {

        $available = disk_free_space($directory);

        $minimum = (int) config(
            'recordings.storage.minimum_free_bytes',
            1073741824
        );

        if (
            $available === false
            || $available < $minimum
        ) {

            throw new RuntimeException(
                'No hay suficiente espacio disponible para grabar.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Analizar archivo con FFprobe
    |--------------------------------------------------------------------------
    */

    public function probe(
        string $absolutePath
    ): array {

        $process = new Process([

            config(
                'recordings.ffprobe_path',
                'ffprobe'
            ),

            '-v',
            'error',

            '-show_format',

            '-show_streams',

            '-of',
            'json',

            $absolutePath,
        ]);

        $process->setTimeout(30);

        $process->mustRun();

        $data = json_decode(
            $process->getOutput(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $streams = collect(
            $data['streams'] ?? []
        );

        $video = $streams->firstWhere(
            'codec_type',
            'video'
        );

        $audio = $streams->firstWhere(
            'codec_type',
            'audio'
        );

        if (! $video) {

            throw new RuntimeException(
                'El archivo no contiene video.'
            );
        }

        $format = $data['format'] ?? [];

        $duration = (float) (
            $format['duration'] ?? 0
        );

        if ($duration <= 0) {

            throw new RuntimeException(
                'La duración del archivo no es válida.'
            );
        }

        clearstatcache(true, $absolutePath);

        return [

            'duration_ms' =>
            (int) round($duration * 1000),

            'size_bytes' =>
            (int) filesize($absolutePath),

            'video_codec' =>
            $video['codec_name'] ?? null,

            'audio_codec' =>
            $audio['codec_name'] ?? null,

            'width' =>
            $video['width'] ?? null,

            'height' =>
            $video['height'] ?? null,

            'fps' => $this->parseFps(
                $video['avg_frame_rate']
                    ?? $video['r_frame_rate']
                    ?? null
            ),

            'has_audio' => $audio !== null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Convertir FPS
    |--------------------------------------------------------------------------
    */

    protected function parseFps(
        ?string $value
    ): ?float {

        if (blank($value)) {
            return null;
        }

        if (! str_contains($value, '/')) {

            return is_numeric($value)
                ? round((float) $value, 2)
                : null;
        }

        [$numerator, $denominator] = explode(
            '/',
            $value,
            2
        );

        if ((float) $denominator <= 0) {
            return null;
        }

        return round(
            (float) $numerator
                / (float) $denominator,
            2
        );
    }
}
