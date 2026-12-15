<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\Events\HikvisionEventService;
use App\Services\Webhooks\DeviceWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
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
}
