<?php

use Illuminate\Support\Facades\Route;
use App\Livewire\Sites\Index as SitesIndex;
use App\Livewire\Sites\Show as SitesShow;
use App\Livewire\Cameras\Index as CamerasIndex;
use App\Livewire\Devices\Index as DevicesIndex;
use App\Livewire\Users\Index as UsersIndex;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Http\Controllers\Streaming\MediaMTXController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::view('/dashboard', 'dashboard')
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Instalaciones
    |--------------------------------------------------------------------------
    */

    Route::get('/sites', SitesIndex::class)
        ->name('sites.index');

    Route::get('/sites/{site}', SitesShow::class)
        ->name('sites.show');

    /*
    |--------------------------------------------------------------------------
    | Dispositivos y cámaras
    |--------------------------------------------------------------------------
    */

    Route::get('/devices', DevicesIndex::class)
        ->name('devices.index');

    Route::get('/cameras', CamerasIndex::class)
        ->name('cameras.index');

    /*
    |--------------------------------------------------------------------------
    | Administración
    |--------------------------------------------------------------------------
    */

    Route::get('/users', UsersIndex::class)
        ->name('users.index');

    Route::get('/settings', SettingsIndex::class)
        ->name('settings.index');

    /*
    |--------------------------------------------------------------------------
    | Streaming
    |--------------------------------------------------------------------------
    */

    Route::match(
        ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],
        '/webrtc/{path}/{resource?}',
        [MediaMTXController::class, 'webrtc']
    )
        ->where('path', '[a-zA-Z0-9_-]+')
        ->where('resource', '.*')
        ->name('streaming.webrtc');
});
