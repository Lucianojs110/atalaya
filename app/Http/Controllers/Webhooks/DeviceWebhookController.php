<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\Events\HikvisionEventService;
use App\Services\Webhooks\DeviceWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class DeviceWebhookController extends Controller
{
    public function __construct(
        protected DeviceWebhookService $webhookService,
        protected HikvisionEventService $hikvisionEventService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Recibir evento del dispositivo
    |--------------------------------------------------------------------------
    */

    public function __invoke(
        Request $request,
        string $token
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Identificar webhook y dispositivo
        |--------------------------------------------------------------------------
        */

        $webhook = $this->webhookService->resolve($token);

        if (! $webhook) {

            return response()->json([
                'success' => false,
                'message' => 'Webhook not found.',
            ], 404);
        }

        $device = $webhook->device;

        try {

            /*
            |--------------------------------------------------------------------------
            | Registrar recepción
            |--------------------------------------------------------------------------
            */

            $webhook->markReceived($request->ip());

            Log::info('Device webhook received', [
                'webhook_id' => $webhook->id,
                'device_id' => $device->id,
                'device_name' => $device->name,
                'brand' => $device->brand,
                'method' => $request->method(),
                'ip' => $request->ip(),
                'content_type' => $request->header('Content-Type'),
                'content_length' => $request->header('Content-Length'),
                'body_size' => strlen($request->getContent()),
                'fields' => array_keys($request->input()),
                'files' => array_keys($request->allFiles()),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Procesar según fabricante
            |--------------------------------------------------------------------------
            */

            $result = match ($device->brand) {

                Device::BRAND_HIKVISION =>
                $this->hikvisionEventService->ingest(
                    $device,
                    $request->getContent()
                ),

                Device::BRAND_DAHUA =>
                $this->logDahuaEvent(
                    $device,
                    $request
                ),

                default => [
                    'success' => true,
                    'status' => 'ignored',
                    'reason' => 'unsupported_device_brand',
                ],
            };

            /*
            |--------------------------------------------------------------------------
            | Actualizar estadísticas
            |--------------------------------------------------------------------------
            */

            if (in_array(
                $result['status'] ?? null,
                ['created', 'duplicate'],
                true
            )) {

                $webhook->markProcessed();
            }

            /*
            |--------------------------------------------------------------------------
            | Registrar resultado
            |--------------------------------------------------------------------------
            */

            Log::info('Device webhook processed', [
                'webhook_id' => $webhook->id,
                'device_id' => $device->id,
                'brand' => $device->brand,
                'result' => $result,
            ]);

            return response()->json($result, 200);
        } catch (InvalidArgumentException $exception) {

            /*
            |--------------------------------------------------------------------------
            | Evento inválido
            |--------------------------------------------------------------------------
            */

            $webhook->markFailed(
                $exception->getMessage()
            );

            Log::warning('Device webhook invalid event', [
                'webhook_id' => $webhook->id,
                'device_id' => $device->id,
                'brand' => $device->brand,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'status' => 'invalid',
                'message' => $exception->getMessage(),
            ], 422);
        } catch (Throwable $exception) {

            /*
            |--------------------------------------------------------------------------
            | Error interno
            |--------------------------------------------------------------------------
            */

            $webhook->markFailed(
                'Error processing webhook.'
            );

            Log::error('Device webhook error', [
                'webhook_id' => $webhook->id,
                'device_id' => $device->id,
                'brand' => $device->brand,
                'exception' => get_class($exception),
            ]);

            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Internal server error.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Dahua - Registro temporal de eventos
    |--------------------------------------------------------------------------
    */

    protected function logDahuaEvent(
        Device $device,
        Request $request
    ): array {

        $body = $request->getContent();

        $contentType = strtolower(
            $request->header('Content-Type', '')
        );

        $isText = mb_check_encoding($body, 'UTF-8')
            && ! str_contains($body, "\0")
            && ! str_contains($contentType, 'image/')
            && ! str_contains($contentType, 'video/')
            && ! str_contains($contentType, 'multipart/');

        /*
        |--------------------------------------------------------------------------
        | Registrar contenido recibido
        |--------------------------------------------------------------------------
        */

        Log::info('DAHUA WEBHOOK DEBUG', [

            'device_id' => $device->id,

            'device_name' => $device->name,

            'received_at' => now()->toIso8601String(),

            'method' => $request->method(),

            'ip' => $request->ip(),

            'headers' => [
                'content_type' => $request->header('Content-Type'),
                'content_length' => $request->header('Content-Length'),
                'user_agent' => $request->header('User-Agent'),
                'accept' => $request->header('Accept'),
            ],

            'query' => $this->sanitizeDebugData(
                $request->query()
            ),

            'input' => $this->sanitizeDebugData(
                $request->input()
            ),

            'body_size' => strlen($body),

            'body_truncated' => strlen($body) > 65536,

            'raw_body' => $isText
                ? mb_strcut($body, 0, 65536, 'UTF-8')
                : '[Contenido binario o multipart omitido]',

            'files' => $this->describeUploadedFiles(
                $request->allFiles()
            ),

        ]);

        /*
        |--------------------------------------------------------------------------
        | Confirmar recepción sin procesar el evento
        |--------------------------------------------------------------------------
        */

        return [
            'success' => true,
            'status' => 'received',
            'brand' => 'dahua',
            'message' => 'Dahua webhook received.',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Información de archivos adjuntos
    |--------------------------------------------------------------------------
    */

    protected function describeUploadedFiles(
        array $files
    ): array {

        $result = [];

        foreach ($files as $key => $file) {

            if (is_array($file)) {

                $result[$key] = $this->describeUploadedFiles($file);

                continue;
            }

            if ($file instanceof UploadedFile) {

                $result[$key] = [
                    'name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                    'valid' => $file->isValid(),
                ];
            }
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Limitar información registrada durante el diagnóstico
    |--------------------------------------------------------------------------
    */

    protected function sanitizeDebugData(
        array $data,
        int $depth = 0
    ): array {

        if ($depth >= 8) {
            return ['[Profundidad máxima alcanzada]'];
        }

        $result = [];

        foreach (array_slice($data, 0, 100, true) as $key => $value) {

            if (preg_match(
                '/password|passwd|pwd|token|secret|authorization|credential|api.?key/i',
                (string) $key
            )) {

                $result[$key] = '[OCULTO]';

                continue;
            }

            if (is_array($value)) {

                $result[$key] = $this->sanitizeDebugData(
                    $value,
                    $depth + 1
                );

                continue;
            }

            if (is_string($value)) {

                $result[$key] = mb_check_encoding($value, 'UTF-8')
                    ? mb_strcut($value, 0, 8192, 'UTF-8')
                    : '[Contenido binario omitido]';

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }
}
