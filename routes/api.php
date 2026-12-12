<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Internal\EzvizEventController;

Route::post(
    '/internal/events/ezviz',
    EzvizEventController::class
)->name('internal.events.ezviz');
