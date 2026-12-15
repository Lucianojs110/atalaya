<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Webhooks\DeviceWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeviceWebhookController extends Controller
{
    public function __construct(
        protected DeviceWebhookService $webhookService
    ) {}

    public function __invoke(
        Request $request,
        string $token
    ): JsonResponse {

        // Identificar webhook y dispositivo
        $webhook = $this->webhookService->resolve($token);

        if (! $webhook) {
            return response()->json([
                'success' => false,
                'message' => 'Webhook not found.',
            ], 404);
        }

        $device = $webhook->device;

        try {

            // Registrar recepción
            $webhook->markReceived($request->ip());

            // Información de diagnóstico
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

            return response()->json([
                'success' => true,
                'message' => 'Event received.',
            ], 200);
        } catch (Throwable $exception) {

            $webhook->markFailed(
                'Error receiving webhook.'
            );

            Log::error('Device webhook error', [
                'webhook_id' => $webhook->id,
                'device_id' => $device->id,
                'exception' => get_class($exception),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error.',
            ], 500);
        }
    }
}
