<?php

namespace App\Services\Recordings;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class EzvizPlaybackService
{
    public function __construct(
        protected RecordingStorageService $storageService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | URL del servicio EZVIZ
    |--------------------------------------------------------------------------
    */

    protected function baseUrl(): string
    {
        return rtrim(
            config(
                'services.ezviz.url',
                'http://127.0.0.1:8097'
            ),
            '/'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Descargar grabación histórica
    |--------------------------------------------------------------------------
    */

    public function download(
        int $accountId,
        string $serial,
        int $channel,
        CarbonInterface $startedAt,
        CarbonInterface $endedAt,
        string $path
    ): array {

        $playbackId = null;
        $temporaryPath = null;

        try {

            if ($endedAt->lessThanOrEqualTo($startedAt)) {

                throw new RuntimeException(
                    'El intervalo de grabación no es válido.'
                );
            }

            if ($endedAt->isFuture()) {

                throw new RuntimeException(
                    'El intervalo de grabación todavía no finalizó.'
                );
            }

            $absolutePath = $this->storageService
                ->prepareLocalPath($path);

            if (is_file($absolutePath)) {

                throw new RuntimeException(
                    'Ya existe un archivo para esta grabación.'
                );
            }

            $temporaryPath = $absolutePath . '.download';

            /*
            |--------------------------------------------------------------------------
            | Solicitar grabación a Python
            |--------------------------------------------------------------------------
            */

            Log::info('Solicitando grabación histórica EZVIZ', [

                'account_id' => $accountId,

                'serial' => $serial,

                'channel' => $channel,

                'started_at' => $startedAt->toIso8601String(),

                'ended_at' => $endedAt->toIso8601String(),

            ]);

            $response = Http::acceptJson()
                ->connectTimeout(10)
                ->timeout(750)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->post(
                    $this->baseUrl() . '/playbacks/download',
                    [

                        'account_id' => $accountId,

                        'serial' => $serial,

                        'channel' => $channel,

                        'started_at' => $startedAt
                            ->copy()
                            ->utc()
                            ->toIso8601String(),

                        'ended_at' => $endedAt
                            ->copy()
                            ->utc()
                            ->toIso8601String(),

                    ]
                );

            if (! $response->successful()) {

                throw new RuntimeException(
                    'Error solicitando grabación EZVIZ. HTTP '
                        . $response->status()
                );
            }

            $result = $response->json();

            if (! ($result['success'] ?? false)) {

                throw new RuntimeException(
                    'EZVIZ no pudo recuperar la grabación.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validar identificador y tamaño
            |--------------------------------------------------------------------------
            */

            $playbackId = $result['playback_id'] ?? null;

            if (
                ! is_string($playbackId)
                || ! preg_match(
                    '/\A[a-f0-9]{32}\z/',
                    $playbackId
                )
            ) {

                throw new RuntimeException(
                    'Identificador de grabación inválido.'
                );
            }

            $expectedSize = (int) (
                $result['size'] ?? 0
            );

            if (
                $expectedSize <= 0
                || $expectedSize > 300 * 1024 * 1024
            ) {

                throw new RuntimeException(
                    'El tamaño de la grabación no es válido.'
                );
            }

            $available = disk_free_space(
                dirname($absolutePath)
            );

            if (
                $available === false
                || $available < $expectedSize + 104857600
            ) {

                throw new RuntimeException(
                    'No hay suficiente espacio disponible.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Transferir MP4 al almacenamiento local
            |--------------------------------------------------------------------------
            */

            $download = Http::connectTimeout(10)
                ->timeout(120)
                ->withOptions([
                    'sink' => $temporaryPath,
                    'allow_redirects' => false,
                ])
                ->get(
                    $this->baseUrl()
                        . "/playbacks/{$playbackId}/file"
                );

            if (! $download->successful()) {

                throw new RuntimeException(
                    'No se pudo transferir la grabación EZVIZ.'
                );
            }

            clearstatcache(true, $temporaryPath);

            if (! is_file($temporaryPath)) {

                throw new RuntimeException(
                    'No se recibió el archivo de grabación.'
                );
            }

            $size = filesize($temporaryPath);

            if ($size !== $expectedSize) {

                throw new RuntimeException(
                    'El tamaño del archivo recibido no coincide.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Confirmar archivo local
            |--------------------------------------------------------------------------
            */

            if (! rename(
                $temporaryPath,
                $absolutePath
            )) {

                throw new RuntimeException(
                    'No se pudo guardar la grabación histórica.'
                );
            }

            clearstatcache(true, $absolutePath);

            /*
            |--------------------------------------------------------------------------
            | Eliminar copia temporal de Python
            |--------------------------------------------------------------------------
            */

            $this->deleteRemoteTemporaryFile(
                $playbackId
            );

            Log::info('Grabación histórica EZVIZ descargada', [

                'account_id' => $accountId,

                'serial' => $serial,

                'playback_id' => $playbackId,

                'path' => $path,

                'size_bytes' => $size,

                'elapsed_seconds' =>
                $result['elapsed_seconds'] ?? null,

            ]);

            return [

                'success' => true,

                'source' => 'sd_playback',

                'disk' => $this->storageService
                    ->localDisk(),

                'path' => $path,

                'absolute_path' => $absolutePath,

                'size_bytes' => $size,

                'started_at' => $startedAt->copy(),

                'ended_at' => $endedAt->copy(),

                'playback_id' => $playbackId,

                'elapsed_seconds' =>
                $result['elapsed_seconds'] ?? null,

                'error' => null,

            ];
        } catch (Throwable $exception) {

            report($exception);

            return [

                'success' => false,

                'source' => 'sd_playback',

                'path' => $path,

                'playback_id' => $playbackId,

                'error' => $exception->getMessage(),

            ];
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
    | Eliminar archivo temporal de Python
    |--------------------------------------------------------------------------
    */

    protected function deleteRemoteTemporaryFile(
        string $playbackId
    ): void {

        try {

            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->delete(
                    $this->baseUrl()
                        . "/playbacks/{$playbackId}"
                );

            if (
                ! $response->successful()
                || ! $response->json('success')
            ) {

                throw new RuntimeException(
                    'No se pudo eliminar el archivo temporal.'
                );
            }
        } catch (Throwable $exception) {

            Log::warning(
                'No se pudo limpiar el playback temporal EZVIZ',
                [

                    'playback_id' => $playbackId,

                    'error' => $exception->getMessage(),

                ]
            );

            // La grabación local ya está disponible.
            // Un fallo de limpieza no invalida la descarga.
        }
    }
}
