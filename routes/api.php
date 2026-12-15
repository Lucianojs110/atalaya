<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Internal\EzvizEventController;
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
| Webhook dinámico de dispositivos
|--------------------------------------------------------------------------
*/

Route::post(
    '/webhooks/{token}',
    DeviceWebhookController::class
)
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:120,1')
    ->name('webhooks.device');
