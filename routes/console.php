<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {

    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Sincronización de streams
|--------------------------------------------------------------------------
*/

Schedule::command('atalaya:sync-streams')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
|--------------------------------------------------------------------------
| Monitoreo de dispositivos P2P
|--------------------------------------------------------------------------
*/

Schedule::command('p2p:check')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->when(fn() => config('p2p.enabled'));

/*
|--------------------------------------------------------------------------
| Monitoreo Dahua Registro activo
|--------------------------------------------------------------------------
*/

Schedule::command('atalaya:sync-auto-register')
    ->everyMinute()
    ->withoutOverlapping(5);
