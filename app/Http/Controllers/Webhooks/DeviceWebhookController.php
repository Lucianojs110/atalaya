<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceWebhook;
use App\Services\Events\DahuaEventService;
use App\Services\Events\HikvisionEventService;
use App\Services\Webhooks\DeviceWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class DeviceWebhookController extends Controller
{
    public function __construct(
        protected DeviceWebhookService $webhookService,
        protected HikvisionEventService $hikvisionEventService,
        protected DahuaEventService $dahuaEventService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Recibir evento mediante token en la URL
    |--------------------------------------------------------------------------
    */

    public function __invoke(
        Request $request,
        string $token
    ): JsonResponse {

        $webhook = $this->webhookService->resolve($token);

        if (! $webhook) {

            return response()->json([
                'success' => false,
                'message' => 'Webhook not found.',
            ], 404);
        }

        return $this->processWebhook(
            $webhook,
            $request
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Dahua - Recibir evento mediante subdominio
    |--------------------------------------------------------------------------
    */

    public function notifyDahua(
        Request $request
    ): Response {

        $webhook = $this->webhookService
            ->resolveFromHost(
                $request->getHost()
            );

        if (! $webhook) {

            return response('Not found', 404)
                ->header('Content-Type', 'text/plain');
        }

        if (
            $webhook->device?->brand
            !== Device::BRAND_DAHUA
        ) {

            return response('Not found', 404)
                ->header('Content-Type', 'text/plain');
        }

        $response = $this->processWebhook(
            $webhook,
            $request
        );

        /*
        |--------------------------------------------------------------------------
        | Responder en texto plano al dispositivo Dahua
        |--------------------------------------------------------------------------
        */

        $statusCode = $response->getStatusCode();

        return response(
            $statusCode === 200 ? 'OK' : 'Error',
            $statusCode
        )->header('Content-Type', 'text/plain');
    }

    /*
    |--------------------------------------------------------------------------
    | Procesamiento compartido de webhooks
    |--------------------------------------------------------------------------
    */

    protected function processWebhook(
        DeviceWebhook $webhook,
        Request $request
    ): JsonResponse {

        $device = $webhook->device;

        try {

            /*
            |--------------------------------------------------------------------------
            | Registrar recepción
            |--------------------------------------------------------------------------
            */

            $webhook->markReceived(
                $request->ip()
            );

            Log::info('Device webhook received', [

                'webhook_id' => $webhook->id,

                'device_id' => $device->id,

                'device_name' => $device->name,

                'brand' => $device->brand,

                'method' => $request->method(),

                'ip' => $request->ip(),

                'content_type' =>
                $request->header('Content-Type'),

                'content_length' =>
                $request->header('Content-Length'),

                'body_size' =>
                strlen($request->getContent()),

                'fields' =>
                array_keys($request->input()),

                'files' =>
                array_keys($request->allFiles()),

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
                $this->processDahuaEvent(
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
                [
                    'created',
                    'duplicate',
                    'ended',
                ],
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

            return response()->json(
                $result,
                200
            );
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

            report($exception);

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
    | Dahua - Procesar evento
    |--------------------------------------------------------------------------
    */

    protected function processDahuaEvent(
        Device $device,
        Request $request
    ): array {

        $body = $request->getContent();

        $contentType = strtolower(
            $request->header('Content-Type', '')
        );

        /*
        |--------------------------------------------------------------------------
        | Ignorar archivos de imagen y video
        |--------------------------------------------------------------------------
        |
        | Por ahora solamente procesamos los eventos JSON.
        | Las grabaciones se recuperan desde el disco del DVR.
        |
        */

        if (
            str_contains($contentType, 'image/')
            || str_contains($contentType, 'video/')
            || str_contains($contentType, 'multipart/')
            || $request->allFiles() !== []
        ) {

            return [

                'success' => true,

                'status' => 'ignored',

                'reason' => 'unsupported_media_payload',

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Validar tamaño y contenido
        |--------------------------------------------------------------------------
        */

        if (strlen($body) > 65536) {

            throw new InvalidArgumentException(
                'El contenido del evento Dahua supera el tamaño permitido.'
            );
        }

        if (
            ! mb_check_encoding($body, 'UTF-8')
            || str_contains($body, "\0")
        ) {

            throw new InvalidArgumentException(
                'El contenido del evento Dahua no es válido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Decodificar JSON
        |--------------------------------------------------------------------------
        */

        $payload = json_decode(
            $body,
            true
        );

        if (
            json_last_error() !== JSON_ERROR_NONE
            || ! is_array($payload)
            || array_is_list($payload)
        ) {

            throw new InvalidArgumentException(
                'El evento Dahua no contiene un JSON válido.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Registrar información básica del evento
        |--------------------------------------------------------------------------
        */

        Log::info('Dahua event received', [

            'device_id' => $device->id,

            'device_name' => $device->name,

            'event_code' => $payload['Code'] ?? null,

            'event_action' => $payload['Action'] ?? null,

            'channel_index' => $payload['Index'] ?? null,

            'received_at' => now()->toIso8601String(),

        ]);

        /*
        |--------------------------------------------------------------------------
        | Procesar inicio o finalización del evento
        |--------------------------------------------------------------------------
        */

        return $this->dahuaEventService->ingest(
            $device,
            $payload
        );
    }
}
