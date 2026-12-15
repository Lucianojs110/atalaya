<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\Recordings\RecorderCallbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecorderCallbackController extends Controller
{
    public function __invoke(
        Request $request,
        RecorderCallbackService $callbackService
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Autenticar motor de grabaciones
        |--------------------------------------------------------------------------
        */

        $expectedToken = (string) config(
            'services.recorder.callback_token',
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
        | Validar resultado de captura
        |--------------------------------------------------------------------------
        */

        $validated = $request->validate([

            'recording_id' => [
                'required',
                'string',
                'max:100',
            ],

            'status' => [
                'required',
                Rule::in([
                    'captured',
                    'failed',
                    'cancelled',
                ]),
            ],

            'output_path' => [
                'nullable',
                'string',
                'max:1024',
            ],

            'requested_duration' => [
                'required',
                'integer',
                'min:1',
            ],

            'captured_seconds' => [
                'required',
                'numeric',
                'min:0',
            ],

            'frames' => [
                'required',
                'integer',
                'min:0',
            ],

            'size_bytes' => [
                'required',
                'integer',
                'min:0',
            ],

            'started_at' => [
                'nullable',
                'date',
            ],

            'first_frame_at' => [
                'nullable',
                'date',
            ],

            'ended_at' => [
                'required',
                'date',
            ],

            'error' => [
                'nullable',
                'string',
                'max:8192',
            ],

        ]);

        /*
        |--------------------------------------------------------------------------
        | Registrar resultado
        |--------------------------------------------------------------------------
        */

        $result = $callbackService->handle(
            $validated
        );

        return response()->json($result);
    }
}
