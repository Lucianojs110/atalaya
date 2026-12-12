<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\Events\EzvizEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EzvizEventController extends Controller
{
    public function __invoke(
        Request $request,
        EzvizEventService $eventService
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Autenticar servicio interno
        |--------------------------------------------------------------------------
        */

        $expectedToken = (string) config(
            'services.ezviz.events_token',
            ''
        );

        $providedToken = (string) $request->bearerToken();

        if (
            $expectedToken === ''
            || $providedToken === ''
            || ! hash_equals($expectedToken, $providedToken)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        /*
        |--------------------------------------------------------------------------
        | Procesar evento EZVIZ
        |--------------------------------------------------------------------------
        */

        $result = $eventService->ingest(
            $request->all()
        );

        return response()->json(
            $result,
            ($result['status'] ?? null) === 'created'
                ? 201
                : 200
        );
    }
}
