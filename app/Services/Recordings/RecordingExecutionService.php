<?php

namespace App\Services\Recordings;

use App\Models\Camera;
use App\Models\CameraStream;
use App\Services\Cameras\CameraStreamService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use Carbon\CarbonInterface;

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
        $endedAt = null;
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
            $stream->refresh();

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

                    $this->stopProcess($process);

                    break;
                }
            }

            // Registrar el fin de la captura, sin incluir
            // el tiempo de conversión y generación de miniatura.

            $endedAt = now();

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

            $originalCodec = $metadata['video_codec'];

            $converted = false;

            /*
            |--------------------------------------------------------------------------
            | Compatibilidad con navegadores
            |--------------------------------------------------------------------------
            |
            | H264: conservar el video original.
            | HEVC: convertir a H264.
            |
            */

            if (
                in_array(
                    $originalCodec,
                    ['hevc', 'h265'],
                    true
                )
            ) {

                $converted = $this->convertToH264(
                    $absolutePath
                );

                if ($converted) {

                    $metadata = $this->probe(
                        $absolutePath
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Generar miniatura
            |--------------------------------------------------------------------------
            |
            | Captura en el segundo 2.
            | Si el video dura menos, utilizar
            | un fotograma cercano al inicio.
            |
            */

            $thumbnailPath = $this->generateThumbnail(
                $path,
                $metadata['duration_ms']
            );

            /*
            |--------------------------------------------------------------------------
            | Resultado final
            |--------------------------------------------------------------------------
            */

            Log::info('Grabación Atalaya finalizada', [
                'camera_id' => $camera->id,
                'path' => $path,
                'size_bytes' => $metadata['size_bytes'],
                'duration_ms' => $metadata['duration_ms'],
                'original_codec' => $originalCodec,
                'video_codec' => $metadata['video_codec'],
                'converted' => $converted,
                'thumbnail_path' => $thumbnailPath,
                'interrupted' => $interrupted,
            ]);

            return [

                'success' => true,

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => $thumbnailPath,

                'started_at' => $startedAt,

                'ended_at' => $endedAt,

                'interrupted' => $interrupted,

                'converted' => $converted,

                'original_codec' => $originalCodec,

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
                $this->stopProcess($process);
            }

            report($exception);

            // No eliminar archivos ante errores.

            return [

                'success' => false,

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => null,

                'started_at' => $startedAt,

                'ended_at' => $endedAt ?? now(),

                'interrupted' => $interrupted,

                'error' => $exception->getMessage(),
            ];
        }
    }


    /*
|--------------------------------------------------------------------------
| Recuperar grabación histórica EZVIZ
|--------------------------------------------------------------------------
*/

    public function recordHistorical(
        CameraStream $stream,
        string $path,
        int $accountId,
        string $serial,
        int $channel,
        CarbonInterface $startedAt,
        CarbonInterface $endedAt
    ): array {

        try {

            $stream->refresh();

            $camera = $stream->camera()->firstOrFail();

            /*
        |--------------------------------------------------------------------------
        | Validar cámara
        |--------------------------------------------------------------------------
        */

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
                    'La configuración de grabación no está disponible.'
                );
            }

            if ($camera->device?->brand !== 'ezviz') {

                throw new RuntimeException(
                    'La cámara no es compatible con playback EZVIZ.'
                );
            }

            /*
        |--------------------------------------------------------------------------
        | Preparar almacenamiento
        |--------------------------------------------------------------------------
        */

            $absolutePath = $this->storageService
                ->prepareLocalPath($path);

            $this->validateAvailableSpace(
                dirname($absolutePath)
            );

            /*
        |--------------------------------------------------------------------------
        | Descargar grabación histórica
        |--------------------------------------------------------------------------
        */

            $result = app(EzvizPlaybackService::class)->download(
                accountId: $accountId,
                serial: $serial,
                channel: $channel,
                startedAt: $startedAt,
                endedAt: $endedAt,
                path: $path
            );

            if (! ($result['success'] ?? false)) {

                throw new RuntimeException(
                    $result['error']
                        ?? 'No se pudo recuperar la grabación histórica.'
                );
            }

            /*
        |--------------------------------------------------------------------------
        | Verificar privacidad nuevamente
        |--------------------------------------------------------------------------
        */

            if (! $this->isCameraOperational($camera->id)) {

                @unlink($absolutePath);

                throw new RuntimeException(
                    'La cámara fue desactivada durante la descarga.'
                );
            }

            /*
        |--------------------------------------------------------------------------
        | Analizar video descargado
        |--------------------------------------------------------------------------
        */

            $metadata = $this->probe($absolutePath);

            $originalCodec = $metadata['video_codec'];

            $converted = false;

            /*
        |--------------------------------------------------------------------------
        | Compatibilidad con navegadores
        |--------------------------------------------------------------------------
        */

            if (
                in_array(
                    $originalCodec,
                    ['hevc', 'h265'],
                    true
                )
            ) {

                $converted = $this->convertToH264(
                    $absolutePath
                );

                if ($converted) {

                    $metadata = $this->probe(
                        $absolutePath
                    );
                }
            }

            /*
        |--------------------------------------------------------------------------
        | Generar miniatura
        |--------------------------------------------------------------------------
        */

            $thumbnailPath = $this->generateThumbnail(
                $path,
                $metadata['duration_ms']
            );

            /*
        |--------------------------------------------------------------------------
        | Verificación final de privacidad
        |--------------------------------------------------------------------------
        */

            if (! $this->isCameraOperational($camera->id)) {

                @unlink($absolutePath);

                if ($thumbnailPath) {

                    @unlink(
                        $this->storageService
                            ->absoluteLocalPath($thumbnailPath)
                    );
                }

                throw new RuntimeException(
                    'La cámara fue desactivada durante el procesamiento.'
                );
            }

            /*
        |--------------------------------------------------------------------------
        | Resultado final
        |--------------------------------------------------------------------------
        */

            Log::info('Grabación histórica EZVIZ finalizada', [

                'camera_id' => $camera->id,

                'source' => 'sd_playback',

                'path' => $path,

                'started_at' => $startedAt->toIso8601String(),

                'ended_at' => $endedAt->toIso8601String(),

                'size_bytes' => $metadata['size_bytes'],

                'duration_ms' => $metadata['duration_ms'],

                'original_codec' => $originalCodec,

                'video_codec' => $metadata['video_codec'],

                'converted' => $converted,

                'elapsed_seconds' =>
                $result['elapsed_seconds'] ?? null,

            ]);

            return [

                'success' => true,

                'source' => 'sd_playback',

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => $thumbnailPath,

                'started_at' => $startedAt->copy(),

                'ended_at' => $endedAt->copy(),

                'interrupted' => false,

                'converted' => $converted,

                'original_codec' => $originalCodec,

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

                'playback_id' =>
                $result['playback_id'] ?? null,

                'elapsed_seconds' =>
                $result['elapsed_seconds'] ?? null,

                'error' => null,

            ];
        } catch (Throwable $exception) {

            report($exception);

            return [

                'success' => false,

                'source' => 'sd_playback',

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => null,

                'started_at' => $startedAt->copy(),

                'ended_at' => $endedAt->copy(),

                'interrupted' => false,

                'error' => $exception->getMessage(),

            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Convertir HEVC a H264
    |--------------------------------------------------------------------------
    */

    public function convertToH264(
        string $absolutePath
    ): bool {

        $temporaryPath = $absolutePath
            . '.h264.tmp.mp4';

        try {

            if (! is_file($absolutePath)) {
                return false;
            }

            $this->validateAvailableSpace(
                dirname($absolutePath)
            );

            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            $originalMetadata = $this->probe(
                $absolutePath
            );

            $process = new Process([

                config(
                    'recordings.ffmpeg_path',
                    'ffmpeg'
                ),

                '-hide_banner',

                '-loglevel',
                'error',

                '-nostdin',

                '-y',

                '-threads',
                '2',

                '-i',
                $absolutePath,

                '-map',
                '0:v:0',

                '-map',
                '0:a:0?',

                '-c:v',
                'libx264',

                '-preset',
                'veryfast',

                '-crf',
                '23',

                '-pix_fmt',
                'yuv420p',

                '-threads',
                '2',

                '-c:a',
                'aac',

                '-b:a',
                '64k',

                '-movflags',
                '+faststart',

                '-f',
                'mp4',

                $temporaryPath,
            ]);

            $process->setTimeout(120);

            $process->mustRun();

            if (
                ! is_file($temporaryPath)
                || filesize($temporaryPath) <= 0
            ) {

                throw new RuntimeException(
                    'No se generó el video H264.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar conversión
            |--------------------------------------------------------------------------
            */

            $metadata = $this->probe(
                $temporaryPath
            );

            if ($metadata['video_codec'] !== 'h264') {

                throw new RuntimeException(
                    'El video convertido no utiliza H264.'
                );
            }

            if (
                abs(
                    $metadata['duration_ms']
                        - $originalMetadata['duration_ms']
                ) > 1000
            ) {

                throw new RuntimeException(
                    'La duración del video convertido no coincide.'
                );
            }

            if (
                $originalMetadata['has_audio']
                && ! $metadata['has_audio']
            ) {

                throw new RuntimeException(
                    'El video convertido perdió el audio.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Reemplazar original
            |--------------------------------------------------------------------------
            |
            | Solo después de verificar correctamente
            | el archivo convertido.
            |
            */

            if (! rename(
                $temporaryPath,
                $absolutePath
            )) {

                throw new RuntimeException(
                    'No se pudo reemplazar el video original.'
                );
            }

            clearstatcache(true, $absolutePath);

            Log::info(
                'Grabación convertida a H264',
                [
                    'path' => $absolutePath,
                    'size_bytes' => $metadata['size_bytes'],
                ]
            );

            return true;
        } catch (Throwable $exception) {

            report($exception);

            Log::warning(
                'No se pudo convertir la grabación a H264',
                [
                    'path' => $absolutePath,
                    'error' => $exception->getMessage(),
                ]
            );

            // El video original permanece intacto.

            return false;
        } finally {

            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Recuperar grabación histórica Dahua
    |--------------------------------------------------------------------------
    */

    public function recordDahuaHistorical(
        CameraStream $stream,
        string $path,
        int $channel,
        CarbonInterface $startedAt,
        CarbonInterface $endedAt,
        bool $recordAudio = false
    ): array {

        $absolutePath = null;
        $downloadedPath = null;
        $temporaryPath = null;
        $thumbnailPath = null;
        $ownsDestination = false;
        $successful = false;

        $startedProcessing = microtime(true);

        try {

            /*
            |--------------------------------------------------------------------------
            | Validar cámara y dispositivo
            |--------------------------------------------------------------------------
            */

            $stream->refresh();

            $camera = $stream->camera()->firstOrFail();

            $device = $camera->device;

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
                    'La configuración de grabación no está disponible.'
                );
            }

            if (
                ! $device
                || $device->brand !== 'dahua'
                || ! $device->isAutoRegisterConfigured()
            ) {

                throw new RuntimeException(
                    'El dispositivo Dahua no tiene registro activo configurado.'
                );
            }

            if (
                $channel < 1
                || $channel !== (int) $camera->channel
            ) {

                throw new RuntimeException(
                    'El canal de grabación Dahua no es válido.'
                );
            }

            $duration = $endedAt->getTimestamp()
                - $startedAt->getTimestamp();

            if ($duration <= 0 || $duration > 600) {

                throw new RuntimeException(
                    'El intervalo histórico Dahua no es válido.'
                );
            }

            if ($endedAt->isFuture()) {

                throw new RuntimeException(
                    'El intervalo histórico todavía no finalizó.'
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
            | Descargar desde el disco del DVR
            |--------------------------------------------------------------------------
            */

            Log::info('Iniciando descarga histórica Dahua', [

                'device_id' => $device->id,

                'camera_id' => $camera->id,

                'channel' => $channel,

                'started_at' => $startedAt->toIso8601String(),

                'ended_at' => $endedAt->toIso8601String(),

                'duration_seconds' => $duration,

            ]);

            $result = app(
                \App\Services\AutoRegister\DahuaAutoRegisterService::class
            )->downloadRecording(

                $device,

                $channel,

                $startedAt,

                $endedAt

            );

            /*
            |--------------------------------------------------------------------------
            | Validar archivo devuelto por Python
            |--------------------------------------------------------------------------
            */

            $downloadDirectory = realpath(
                '/opt/atalaya-dahua-sdk/storage/downloads'
            );

            $resolvedPath = realpath(
                (string) ($result['path'] ?? '')
            );

            if (
                $downloadDirectory === false
                || $resolvedPath === false
                || dirname($resolvedPath) !== $downloadDirectory
                || ! str_starts_with(
                    basename($resolvedPath),
                    "dahua-{$device->id}-ch{$channel}-"
                )
                || strtolower(
                    pathinfo($resolvedPath, PATHINFO_EXTENSION)
                ) !== 'mp4'
                || ! is_file($resolvedPath)
                || ! is_readable($resolvedPath)
                || filesize($resolvedPath) <= 0
            ) {

                throw new RuntimeException(
                    'El archivo descargado desde Dahua no es válido.'
                );
            }

            $downloadedPath = $resolvedPath;

            /*
            |--------------------------------------------------------------------------
            | Verificar privacidad después de descargar
            |--------------------------------------------------------------------------
            */

            if (! $this->isCameraOperational($camera->id)) {

                throw new RuntimeException(
                    'La cámara fue desactivada durante la descarga.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Analizar archivo original
            |--------------------------------------------------------------------------
            */

            $originalMetadata = $this->probe(
                $downloadedPath
            );

            $originalCodec = $originalMetadata['video_codec'];

            $converted = false;

            /*
            |--------------------------------------------------------------------------
            | Importar grabación al almacenamiento local
            |--------------------------------------------------------------------------
            */

            $temporaryPath = $absolutePath
                . '.'
                . \Illuminate\Support\Str::uuid()
                . '.tmp.mp4';

            if (
                ! $recordAudio
                && $originalMetadata['has_audio']
            ) {

                /*
                |--------------------------------------------------------------------------
                | Eliminar audio sin recodificar el video
                |--------------------------------------------------------------------------
                */

                $process = new Process([

                    config(
                        'recordings.ffmpeg_path',
                        'ffmpeg'
                    ),

                    '-hide_banner',

                    '-loglevel',
                    'error',

                    '-nostdin',

                    '-n',

                    '-i',
                    $downloadedPath,

                    '-map',
                    '0:v:0',

                    '-c:v',
                    'copy',

                    '-an',

                    '-movflags',
                    '+faststart',

                    '-f',
                    'mp4',

                    $temporaryPath,

                ]);

                $process->setTimeout(120);

                $process->mustRun();
            } else {

                if (! copy(
                    $downloadedPath,
                    $temporaryPath
                )) {

                    throw new RuntimeException(
                        'No se pudo importar la grabación Dahua.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Verificar archivo importado
            |--------------------------------------------------------------------------
            */

            $metadata = $this->probe(
                $temporaryPath
            );

            if (
                ! $recordAudio
                && $metadata['has_audio']
            ) {

                throw new RuntimeException(
                    'No se pudo eliminar el audio de la grabación.'
                );
            }

            if (
                ! is_file($temporaryPath)
                || filesize($temporaryPath) <= 0
            ) {

                throw new RuntimeException(
                    'La grabación importada está vacía.'
                );
            }

            if (
                file_exists($absolutePath)
                || ! rename(
                    $temporaryPath,
                    $absolutePath
                )
            ) {

                throw new RuntimeException(
                    'No se pudo guardar la grabación Dahua.'
                );
            }

            $ownsDestination = true;

            /*
            |--------------------------------------------------------------------------
            | Compatibilidad con navegadores
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $originalCodec,
                    ['hevc', 'h265'],
                    true
                )
            ) {

                $converted = $this->convertToH264(
                    $absolutePath
                );
            }

            $metadata = $this->probe(
                $absolutePath
            );

            /*
            |--------------------------------------------------------------------------
            | Generar miniatura
            |--------------------------------------------------------------------------
            */

            $thumbnailPath = $this->generateThumbnail(

                $path,

                $metadata['duration_ms']

            );

            /*
            |--------------------------------------------------------------------------
            | Verificación final de privacidad
            |--------------------------------------------------------------------------
            */

            if (! $this->isCameraOperational($camera->id)) {

                throw new RuntimeException(
                    'La cámara fue desactivada durante el procesamiento.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Resultado final
            |--------------------------------------------------------------------------
            */

            $elapsedSeconds = round(
                microtime(true) - $startedProcessing,
                2
            );

            Log::info('Grabación histórica Dahua finalizada', [

                'device_id' => $device->id,

                'camera_id' => $camera->id,

                'channel' => $channel,

                'source' => 'dvr_playback',

                'path' => $path,

                'requested_duration_seconds' => $duration,

                'duration_ms' => $metadata['duration_ms'],

                'size_bytes' => $metadata['size_bytes'],

                'video_codec' => $metadata['video_codec'],

                'has_audio' => $metadata['has_audio'],

                'converted' => $converted,

                'elapsed_seconds' => $elapsedSeconds,

            ]);

            $successful = true;

            return [

                'success' => true,

                'source' => 'dvr_playback',

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => $thumbnailPath,

                'started_at' => $startedAt->copy(),

                'ended_at' => $endedAt->copy(),

                'interrupted' => false,

                'converted' => $converted,

                'original_codec' => $originalCodec,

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

                'elapsed_seconds' => $elapsedSeconds,

                'error' => null,

            ];
        } catch (Throwable $exception) {

            report($exception);

            Log::error(
                'Error recuperando grabación histórica Dahua',
                [

                    'channel' => $channel,

                    'path' => $path,

                    'error' => $exception->getMessage(),

                ]
            );

            return [

                'success' => false,

                'source' => 'dvr_playback',

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'thumbnail_path' => null,

                'started_at' => $startedAt->copy(),

                'ended_at' => $endedAt->copy(),

                'interrupted' => false,

                'error' => $exception->getMessage(),

            ];
        } finally {

            /*
            |--------------------------------------------------------------------------
            | Limpiar archivos temporales
            |--------------------------------------------------------------------------
            */

            if (
                $temporaryPath
                && is_file($temporaryPath)
            ) {

                @unlink($temporaryPath);
            }

            if (! $successful) {

                if (
                    $ownsDestination
                    && $absolutePath
                    && is_file($absolutePath)
                ) {

                    @unlink($absolutePath);
                }

                if ($thumbnailPath) {

                    @unlink(
                        $this->storageService
                            ->absoluteLocalPath($thumbnailPath)
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Limpiar descarga temporal del servicio Python
            |--------------------------------------------------------------------------
            */

            if (
                $downloadedPath
                && is_file($downloadedPath)
            ) {

                if (! @unlink($downloadedPath)) {

                    Log::warning(
                        'No se pudo eliminar la descarga temporal Dahua',
                        [
                            'path' => $downloadedPath,
                        ]
                    );
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Generar miniatura JPG
    |--------------------------------------------------------------------------
    */

    public function generateThumbnail(
        string $videoPath,
        ?int $durationMs = null
    ): ?string {

        $temporaryPath = null;

        try {

            $absoluteVideoPath = $this->storageService
                ->absoluteLocalPath($videoPath);

            if (! is_file($absoluteVideoPath)) {
                return null;
            }

            if ($durationMs === null) {

                $metadata = $this->probe(
                    $absoluteVideoPath
                );

                $durationMs =
                    $metadata['duration_ms'];
            }

            /*
            |--------------------------------------------------------------------------
            | Seleccionar segundo de captura
            |--------------------------------------------------------------------------
            */

            $second = $durationMs > 2100
                ? 2.0
                : max(
                    0,
                    ($durationMs / 1000) / 2
                );

            /*
            |--------------------------------------------------------------------------
            | Generar ruta de miniatura
            |--------------------------------------------------------------------------
            */

            $thumbnailPath = dirname($videoPath)
                . '/'
                . pathinfo(
                    $videoPath,
                    PATHINFO_FILENAME
                )
                . '.jpg';

            $absoluteThumbnailPath = $this->storageService
                ->prepareLocalPath($thumbnailPath);

            $temporaryPath = $absoluteThumbnailPath
                . '.tmp.jpg';

            /*
            |--------------------------------------------------------------------------
            | Extraer fotograma
            |--------------------------------------------------------------------------
            */

            $process = new Process([

                config(
                    'recordings.ffmpeg_path',
                    'ffmpeg'
                ),

                '-hide_banner',

                '-loglevel',
                'error',

                '-nostdin',

                '-y',

                '-ss',
                (string) $second,

                '-threads',
                '2',

                '-i',
                $absoluteVideoPath,

                '-map',
                '0:v:0',

                '-frames:v',
                '1',

                '-vf',
                "scale='min(640,iw)':-2",

                '-q:v',
                '3',

                '-threads',
                '1',

                '-f',
                'image2',

                $temporaryPath,
            ]);

            $process->setTimeout(30);

            $process->mustRun();

            if (
                ! is_file($temporaryPath)
                || filesize($temporaryPath) <= 0
                || @getimagesize($temporaryPath) === false
            ) {

                throw new RuntimeException(
                    'No se pudo generar una miniatura válida.'
                );
            }

            if (! rename(
                $temporaryPath,
                $absoluteThumbnailPath
            )) {

                throw new RuntimeException(
                    'No se pudo guardar la miniatura.'
                );
            }

            Log::info(
                'Miniatura de grabación generada',
                [
                    'video_path' => $videoPath,
                    'thumbnail_path' => $thumbnailPath,
                    'second' => $second,
                ]
            );

            return $thumbnailPath;
        } catch (Throwable $exception) {

            report($exception);

            // Un fallo de miniatura no invalida el video.

            return null;
        } finally {

            if (
                $temporaryPath
                && is_file($temporaryPath)
            ) {
                @unlink($temporaryPath);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Detener FFmpeg
    |--------------------------------------------------------------------------
    */

    protected function stopProcess(
        Process $process
    ): void {

        if (! $process->isRunning()) {
            return;
        }

        try {

            if (DIRECTORY_SEPARATOR === '/') {

                // SIGINT permite finalizar el contenedor MP4.

                $process->signal(2);

                $deadline = microtime(true) + 5;

                while (
                    $process->isRunning()
                    && microtime(true) < $deadline
                ) {
                    usleep(100000);
                }
            }

            if ($process->isRunning()) {
                $process->stop(3);
            }
        } catch (Throwable $exception) {

            report($exception);

            if ($process->isRunning()) {
                $process->stop(0);
            }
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

        if (! $this->isCameraOperational(
            $camera->id
        )) {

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

            usleep(200000);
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

            // Reducir el análisis inicial.
            '-probesize',
            '32768',

            '-analyzeduration',
            '100000',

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
