<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="theme-color" content="#0f766e">

    <meta name="apple-mobile-web-app-capable" content="yes">

    <title>{{ config('app.name', 'Atalaya') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @fluxAppearance

</head>

<body class="min-h-dvh bg-slate-50 text-slate-900
             antialiased dark:bg-zinc-950 dark:text-white">

    @php

        $user = auth()->user();

        $navigation = [
            [
                'label' => 'Inicio',
                'icon' => 'home',
                'route' => 'customer.dashboard',
            ],
            [
                'label' => 'Cámaras',
                'icon' => 'video-camera',
                'route' => 'customer.cameras',
            ],
            [
                'label' => 'Alertas',
                'icon' => 'bell',
                'route' => 'customer.events',
            ],
            [
                'label' => 'Grabaciones',
                'icon' => 'film',
                'route' => 'customer.recordings',
            ],
            [
                'label' => 'Ajustes',
                'icon' => 'cog-6-tooth',
                'route' => 'customer.settings',
            ],
        ];

    @endphp

    {{-- ========================================== --}}
    {{-- CABECERA --}}
    {{-- ========================================== --}}

    <header
        class="sticky top-0 z-40 border-b border-slate-200
               bg-white dark:border-zinc-800 dark:bg-zinc-900"
        style="padding-top: env(safe-area-inset-top, 0px);">

        <div class="mx-auto flex h-16 max-w-6xl
                    items-center justify-between gap-3 px-4 sm:px-6">

            {{-- Logo --}}

            <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center">

                <img src="{{ asset('images/logo.png') }}" alt="Atalaya"
                    class="h-auto w-36 object-contain
                           sm:w-44 dark:hidden">

                <img src="{{ asset('images/logo-dark.png') }}" alt="Atalaya"
                    class="hidden h-auto w-36 object-contain
                           sm:w-44 dark:block">

            </a>

            {{-- Acciones de cabecera --}}

            <div class="flex shrink-0 items-center gap-2">

                {{-- Notificaciones --}}

                @if (\Illuminate\Support\Facades\Route::has('customer.events'))
                    <a href="{{ route('customer.events') }}" wire:navigate aria-label="Notificaciones"
                        class="inline-flex size-11 items-center
                               justify-center rounded-xl
                               text-slate-600 transition
                               hover:bg-slate-100
                               dark:text-zinc-300
                               dark:hover:bg-zinc-800">

                        <flux:icon.bell class="size-6" />

                    </a>
                @endif

                {{-- Usuario --}}

                <flux:dropdown position="bottom" align="end">

                    <button type="button" aria-label="Mi cuenta"
                        class="inline-flex size-11 items-center
                               justify-center rounded-full
                               bg-teal-600/10 text-teal-700
                               transition hover:bg-teal-600/20
                               dark:text-teal-400">

                        <span class="text-sm font-semibold">

                            {{ str($user->name)->substr(0, 2)->upper()->toString() }}

                        </span>

                    </button>

                    <flux:menu class="min-w-64">

                        <div class="px-3 py-3">

                            <div class="font-medium">

                                {{ $user->name }}

                            </div>

                            <div class="mt-1 break-all text-xs
                                        text-zinc-500">

                                {{ $user->email }}

                            </div>

                        </div>

                        <flux:menu.separator />

                        {{-- Apariencia --}}

                        <div class="space-y-2 px-3 py-2">

                            <div class="text-xs font-medium
                                        text-zinc-500">

                                Apariencia

                            </div>

                            <flux:radio.group x-data x-model="$flux.appearance" variant="segmented" size="sm">

                                <flux:radio value="light" icon="sun" aria-label="Modo claro" />

                                <flux:radio value="dark" icon="moon" aria-label="Modo oscuro" />

                                <flux:radio value="system" icon="computer-desktop"
                                    aria-label="Apariencia del sistema" />

                            </flux:radio.group>

                        </div>

                        <flux:menu.separator />

                        {{-- Cerrar sesión --}}

                        <form method="POST" action="{{ route('logout') }}">

                            @csrf

                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">

                                Cerrar sesión

                            </flux:menu.item>

                        </form>

                    </flux:menu>

                </flux:dropdown>

            </div>

        </div>

    </header>

    {{-- ========================================== --}}
    {{-- NAVEGACIÓN DE ESCRITORIO --}}
    {{-- ========================================== --}}

    <div
        class="hidden border-b border-slate-200 bg-white
                dark:border-zinc-800 dark:bg-zinc-900 md:block">

        <nav class="mx-auto flex max-w-6xl items-center
                    justify-center gap-2 px-6 py-2">

            @foreach ($navigation as $item)
                @if (\Illuminate\Support\Facades\Route::has($item['route']))
                    @php

                        $active = request()->routeIs($item['route']);

                    @endphp

                    <a href="{{ route($item['route']) }}" wire:navigate @class([
                        'flex min-h-11 items-center gap-2 rounded-xl px-5 py-3 text-sm font-medium transition',
                    
                        'bg-teal-600/10 text-teal-700 dark:text-teal-400' => $active,
                    
                        'text-slate-600 hover:bg-slate-100 dark:text-zinc-400 dark:hover:bg-zinc-800' => !$active,
                    ])>

                        <flux:icon :name="$item['icon']" class="size-5" />

                        {{ $item['label'] }}

                    </a>
                @endif
            @endforeach

        </nav>

    </div>

    {{-- ========================================== --}}
    {{-- CONTENIDO PRINCIPAL --}}
    {{-- ========================================== --}}

    <main class="mx-auto w-full max-w-6xl
               px-4 pt-5 sm:px-6 sm:pt-8
               md:pb-10"
        style="padding-bottom: calc(100px + env(safe-area-inset-bottom, 0px));">

        {{ $slot }}

    </main>

    {{-- ========================================== --}}
    {{-- NAVEGACIÓN INFERIOR MÓVIL --}}
    {{-- ========================================== --}}

    <nav class="fixed inset-x-0 bottom-0 z-50
               border-t border-slate-200
               bg-white dark:border-zinc-800
               dark:bg-zinc-900 md:hidden"
        style="padding-bottom: env(safe-area-inset-bottom, 0px);">

        <div class="mx-auto flex max-w-lg items-stretch
                    justify-around px-1 py-2">

            @foreach ($navigation as $item)
                @if (\Illuminate\Support\Facades\Route::has($item['route']))
                    @php

                        $active = request()->routeIs($item['route']);

                    @endphp

                    <a href="{{ route($item['route']) }}" wire:navigate @class([
                        'flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1 py-1 transition',
                    
                        'text-teal-700 dark:text-teal-400' => $active,
                    
                        'text-slate-500 hover:bg-slate-100 dark:text-zinc-400 dark:hover:bg-zinc-800' => !$active,
                    ])>

                        <div @class([
                            'flex h-8 w-12 items-center justify-center rounded-xl transition',
                        
                            'bg-teal-600/10' => $active,
                        ])>

                            <flux:icon :name="$item['icon']" class="size-6" />

                        </div>

                        <span @class([
                            'truncate text-[11px]',
                        
                            'font-semibold' => $active,
                        
                            'font-medium' => !$active,
                        ])>

                            {{ $item['label'] }}

                        </span>

                    </a>
                @endif
            @endforeach

        </div>

    </nav>

    @fluxScripts

</body>

</html>
