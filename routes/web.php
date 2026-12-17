<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

use App\Livewire\Sites\Index as SitesIndex;
use App\Livewire\Sites\Show as SitesShow;

use App\Livewire\Cameras\Index as CamerasIndex;
use App\Livewire\Devices\Index as DevicesIndex;
use App\Livewire\Users\Index as UsersIndex;
use App\Livewire\Settings\Index as SettingsIndex;

use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Livewire\Customer\Cameras as CustomerCameras;
use App\Livewire\Customer\Events as CustomerEvents;
use App\Livewire\Customer\Recordings as CustomerRecordings;

use App\Http\Controllers\Streaming\MediaMTXController;
use App\Http\Controllers\Customer\MediaController;

/*
|--------------------------------------------------------------------------
| Dahua - Centro de alarmas (diagnóstico temporal)
|--------------------------------------------------------------------------
*/

Route::post('/cgi-bin/NotifyEvent', function (Request $request) {

    $body = $request->getContent();

    $contentType = strtolower(
        $request->header('Content-Type', '')
    );

    $isText = str_contains($contentType, 'json')
        || str_contains($contentType, 'xml')
        || str_starts_with($contentType, 'text/');

    $preview = null;

    if ($isText) {
        $preview = substr($body, 0, 8192);

        $preview = preg_replace(
            '/("(?:password|passwd|token|secret|authorization|username)"\s*:\s*)"[^"]*"/i',
            '$1"[REDACTED]"',
            $preview
        );

        $preview = preg_replace(
            '/(<(?:password|passwd|token|secret|authorization|username)\b[^>]*>).*?(<\/[^>]+>)/is',
            '$1[REDACTED]$2',
            $preview
        );
    }

    Log::warning('DAHUA NOTIFY EVENT DEBUG', [
        'received_at' => now()->toIso8601String(),
        'method' => $request->method(),
        'path' => $request->path(),
        'ip' => $request->ip(),

        'headers' => [
            'content_type' => $request->header('Content-Type'),
            'content_length' => $request->header('Content-Length'),
            'user_agent' => $request->header('User-Agent'),
            'accept' => $request->header('Accept'),
        ],

        'query_fields' => array_keys($request->query()),
        'input_fields' => array_keys($request->input()),
        'file_fields' => array_keys($request->allFiles()),

        'body_size' => strlen($body),
        'body_truncated' => strlen($body) > 8192,
        'raw_body' => $preview,
    ]);

    return response('OK', 200)
        ->header('Content-Type', 'text/plain');
})
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('webhooks.dahua.notify');

/*
|--------------------------------------------------------------------------
| Inicio
|--------------------------------------------------------------------------
*/

Route::get('/', function () {

    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| Dashboard según rol
|--------------------------------------------------------------------------
*/

Route::get('/dashboard', function () {

    $user = auth()->user();

    // Administradores e instaladores.

    if ($user->hasAnyRole([
        'super_admin',
        'installer',
    ])) {

        return view('dashboard');
    }

    // Operadores de monitoreo.

    if ($user->hasRole('operator')) {

        return redirect()->route('cameras.index');
    }

    // Clientes y visualizadores.

    if ($user->hasAnyRole([
        'customer',
        'viewer',
    ])) {

        return redirect()->route('customer.dashboard');
    }

    abort(403, 'El usuario no tiene un rol habilitado.');
})
    ->middleware('auth')
    ->name('dashboard');

/*
|--------------------------------------------------------------------------
| Rutas autenticadas
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {

    Route::prefix('customer')
        ->name('customer.')
        ->middleware('role:customer|viewer|super_admin')
        ->group(function () {

            Route::get('/', CustomerDashboard::class)
                ->name('dashboard');

            Route::get('/cameras', CustomerCameras::class)
                ->name('cameras');

            Route::get('/events', CustomerEvents::class)
                ->name('events');

            Route::get('/recordings', CustomerRecordings::class)
                ->name('recordings');

            /*
            |--------------------------------------------------------------------------
            | Archivos multimedia privados
            |--------------------------------------------------------------------------
            */

            Route::get(
                '/events/{event}/snapshot',
                [MediaController::class, 'snapshot']
            )
                ->whereUuid('event')
                ->name('events.snapshot');

            Route::get(
                '/recordings/{recording}/video',
                [MediaController::class, 'video']
            )
                ->whereUuid('recording')
                ->name('recordings.video');

            Route::get(
                '/recordings/{recording}/thumbnail',
                [MediaController::class, 'thumbnail']
            )
                ->whereUuid('recording')
                ->name('recordings.thumbnail');

            Route::get(
                '/recordings/{recording}/download',
                [MediaController::class, 'download']
            )
                ->whereUuid('recording')
                ->name('recordings.download');
        });

    /*
    |--------------------------------------------------------------------------
    | Panel profesional
    |--------------------------------------------------------------------------
    */

    Route::middleware(
        'role:super_admin|installer|operator'
    )->group(function () {

        Route::get('/cameras', CamerasIndex::class)
            ->name('cameras.index');
    });

    /*
    |--------------------------------------------------------------------------
    | Instalaciones y dispositivos
    |--------------------------------------------------------------------------
    */

    Route::middleware(
        'role:super_admin|installer'
    )->group(function () {

        Route::get('/sites', SitesIndex::class)
            ->name('sites.index');

        Route::get('/sites/{site}', SitesShow::class)
            ->name('sites.show');

        Route::get('/devices', DevicesIndex::class)
            ->name('devices.index');
    });

    /*
    |--------------------------------------------------------------------------
    | Administración
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:super_admin')
        ->group(function () {

            Route::get('/users', UsersIndex::class)
                ->name('users.index');

            Route::get('/settings', SettingsIndex::class)
                ->name('settings.index');
        });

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
