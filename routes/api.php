<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Internal\EzvizEventController;
use App\Http\Controllers\Internal\RecorderCallbackController;
use App\Http\Controllers\Webhooks\DeviceWebhookController;

/*
|--------------------------------------------------------------------------
| Eventos internos EZVIZ
|--------------------------------------------------------------------------
*/

Route::post(
    '/internal/events/ezviz',
    EzvizEventController::class
)->name('internal.events.ezviz');

/*
|--------------------------------------------------------------------------
| Atalaya Recorder - Resultados de captura
|--------------------------------------------------------------------------
*/

Route::post(
    '/internal/recorder/callback',
    RecorderCallbackController::class
)->name('internal.recorder.callback');

/*
|--------------------------------------------------------------------------
| Webhook de dispositivos
|--------------------------------------------------------------------------
*/

Route::post(
    '/w/{token}',
    DeviceWebhookController::class
)
    ->where('token', '[a-zA-Z0-9]{8}')
    ->middleware('throttle:120,1')
    ->name('webhooks.device');

/*
|--------------------------------------------------------------------------
| Compatibilidad con webhooks anteriores
|--------------------------------------------------------------------------
*/

Route::post(
    '/webhooks/{token}',
    DeviceWebhookController::class
)
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:120,1')
    ->name('webhooks.device.legacy');
