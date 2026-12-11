<div class="space-y-6">

    {{-- ========================================== --}}
    {{-- BIENVENIDA --}}
    {{-- ========================================== --}}

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <div class="text-sm text-slate-500 dark:text-zinc-400">

                Hola, {{ auth()->user()->name }}

            </div>

            <h1 class="mt-1 text-2xl font-semibold tracking-tight">

                Mi seguridad

            </h1>

        </div>

        @if ($sites->count() > 1)

            <div class="w-full sm:w-64">

                <flux:select wire:model.live="siteId">

                    <flux:select.option value="">
                        Seleccionar instalación
                    </flux:select.option>

                    @foreach ($sites as $site)
                        <flux:select.option value="{{ $site->id }}">

                            {{ $site->name }}

                        </flux:select.option>
                    @endforeach

                </flux:select>

            </div>

        @endif

    </div>

    {{-- ========================================== --}}
    {{-- MENSAJES --}}
    {{-- ========================================== --}}

    @if ($successMessage || $errorMessage)

        <div @class([
            'flex items-center gap-3 rounded-xl border p-4 text-sm',
        
            'border-green-500/20 bg-green-500/10 text-green-600 dark:text-green-400' => $successMessage,
        
            'border-red-500/20 bg-red-500/10 text-red-600 dark:text-red-400' => $errorMessage,
        ])>

            @if ($successMessage)
                <flux:icon.check-circle class="size-5 shrink-0" />
            @else
                <flux:icon.exclamation-circle class="size-5 shrink-0" />
            @endif

            <span class="flex-1">

                {{ $successMessage ?: $errorMessage }}

            </span>

            <button type="button" wire:click="clearMessages" class="flex size-9 items-center justify-center rounded-lg"
                aria-label="Cerrar mensaje">

                <flux:icon.x-mark class="size-5" />

            </button>

        </div>

    @endif

    @if ($currentSite)

        @php

            $siteEnabled = (bool) $currentSite->protection_enabled;

            $sitePaused = $siteEnabled && $currentSite->protection_paused_until?->isFuture();

            $status = $protection['status'] ?? 'unconfigured';

            $statusColor = $protection['color'] ?? 'zinc';

            $timezone = $currentSite->timezone ?: config('app.timezone', 'UTC');

        @endphp

        {{-- ========================================== --}}
        {{-- INSTALACIÓN --}}
        {{-- ========================================== --}}

        <div
            class="flex items-center gap-3 rounded-xl border
                    border-slate-200 bg-white p-4
                    dark:border-zinc-800 dark:bg-zinc-900">

            <div
                class="flex size-12 shrink-0 items-center
                        justify-center rounded-xl bg-slate-100
                        text-slate-600 dark:bg-zinc-800
                        dark:text-zinc-300">

                <flux:icon.home class="size-6" />

            </div>

            <div class="min-w-0 flex-1">

                <div class="truncate font-semibold">

                    {{ $currentSite->name }}

                </div>

                <div class="mt-0.5 truncate text-sm
                            text-slate-500 dark:text-zinc-400">

                    {{ $currentSite->address ?: 'Mi instalación' }}

                </div>

            </div>

            <div class="text-right">

                <div class="text-lg font-semibold">

                    {{ $statistics['total'] }}

                </div>

                <div class="text-xs text-slate-500">

                    Cámaras

                </div>

            </div>

        </div>

        {{-- ========================================== --}}
        {{-- PROTECCIÓN PRINCIPAL --}}
        {{-- ========================================== --}}

        <section wire:poll.visible.30s
            class="overflow-hidden rounded-2xl border
                   border-slate-200 bg-white
                   dark:border-zinc-800 dark:bg-zinc-900">

            <div class="flex flex-col items-center
                        px-5 py-8 text-center sm:py-10">

                {{-- Icono principal --}}

                <div @class([
                    'flex size-24 items-center justify-center rounded-full',
                
                    'bg-emerald-500/10 text-emerald-500' => $statusColor === 'green',
                
                    'bg-amber-500/10 text-amber-500' => $statusColor === 'amber',
                
                    'bg-slate-100 text-slate-400 dark:bg-zinc-800 dark:text-zinc-500' =>
                        $statusColor === 'zinc',
                ])>

                    <flux:icon :name="$protection['icon']" class="size-12" />

                </div>

                {{-- Estado --}}

                <h2 class="mt-5 text-xl font-semibold
                           tracking-tight sm:text-2xl">

                    {{ $protection['label'] }}

                </h2>

                <p
                    class="mt-2 max-w-md text-sm leading-relaxed
                          text-slate-500 dark:text-zinc-400">

                    {{ $protection['description'] }}

                </p>

                {{-- Estado de cámaras protegidas --}}

                <div
                    class="mt-5 flex items-center gap-2
                            rounded-full bg-slate-100 px-4 py-2
                            text-sm dark:bg-zinc-800">

                    <span @class([
                        'size-2 rounded-full',
                    
                        'bg-emerald-500' => $statistics['protected'] > 0,
                    
                        'bg-zinc-400' => $statistics['protected'] === 0,
                    ])></span>

                    <span>

                        {{ $statistics['protected'] }}
                        de
                        {{ $statistics['total'] }}
                        cámaras protegidas

                    </span>

                </div>

                {{-- Pausa vigente --}}

                @if ($sitePaused)
                    <div
                        class="mt-4 text-sm font-medium
                                text-amber-600 dark:text-amber-400">

                        Pausada hasta

                        {{ $currentSite->protection_paused_until->copy()->setTimezone($timezone)->format('d/m H:i') }}

                    </div>
                @endif

                {{-- ========================================== --}}
                {{-- ACCIONES DE PROTECCIÓN --}}
                {{-- ========================================== --}}

                @if ($canManageProtection)

                    <div class="mt-7 w-full max-w-sm space-y-3">

                        @if (!$siteEnabled)

                            {{-- Activar --}}

                            <button type="button" wire:click="enableProtection" wire:loading.attr="disabled"
                                class="flex min-h-14 w-full items-center
                                       justify-center gap-3 rounded-xl
                                       bg-teal-700 px-5 py-4 font-semibold
                                       text-white transition
                                       hover:bg-teal-800
                                       disabled:opacity-50">

                                <flux:icon.shield-check class="size-6" />

                                Activar protección

                            </button>
                        @elseif ($sitePaused)
                            {{-- Reanudar --}}

                            <button type="button" wire:click="resumeProtection" wire:loading.attr="disabled"
                                class="flex min-h-14 w-full items-center
                                       justify-center gap-3 rounded-xl
                                       bg-teal-700 px-5 py-4 font-semibold
                                       text-white transition
                                       hover:bg-teal-800
                                       disabled:opacity-50">

                                <flux:icon.play class="size-6" />

                                Reanudar protección

                            </button>
                        @else
                            {{-- Desactivar --}}

                            <button type="button" wire:click="disableProtection"
                                wire:confirm="¿Desactivar la protección de esta instalación?"
                                wire:loading.attr="disabled"
                                class="flex min-h-14 w-full items-center
                                       justify-center gap-3 rounded-xl
                                       border border-slate-300 px-5 py-4
                                       font-semibold transition
                                       hover:bg-slate-100
                                       dark:border-zinc-700
                                       dark:hover:bg-zinc-800
                                       disabled:opacity-50">

                                <flux:icon.shield-exclamation class="size-6" />

                                Desactivar protección

                            </button>

                            {{-- Pausar --}}

                            <flux:dropdown class="w-full">

                                <button type="button"
                                    class="flex min-h-12 w-full items-center
                                           justify-center gap-2 rounded-xl
                                           text-sm font-medium text-slate-600
                                           transition hover:bg-slate-100
                                           dark:text-zinc-300
                                           dark:hover:bg-zinc-800">

                                    <flux:icon.clock class="size-5" />

                                    Pausar protección

                                    <flux:icon.chevron-down class="size-4" />

                                </button>

                                <flux:menu>

                                    @foreach ([
        15 => '15 minutos',
        30 => '30 minutos',
        60 => '1 hora',
        120 => '2 horas',
        240 => '4 horas',
        480 => '8 horas',
        1440 => '24 horas',
    ] as $minutes => $label)
                                        <flux:menu.item icon="clock"
                                            wire:click="pauseProtection({{ $minutes }})"
                                            wire:loading.attr="disabled">

                                            {{ $label }}

                                        </flux:menu.item>
                                    @endforeach

                                </flux:menu>

                            </flux:dropdown>

                        @endif

                    </div>

                    <div wire:loading wire:target="enableProtection,disableProtection,pauseProtection,resumeProtection"
                        class="mt-4 text-sm text-slate-500">

                        <div class="flex items-center gap-2">

                            <flux:icon.arrow-path class="size-4 animate-spin" />

                            Actualizando protección...

                        </div>

                    </div>

                @endif

            </div>

            {{-- Pie de protección --}}

            <div
                class="border-t border-slate-100
                        bg-slate-50 px-4 py-3 text-center
                        text-xs text-slate-500
                        dark:border-zinc-800 dark:bg-zinc-950/40
                        dark:text-zinc-400">

                Activar o desactivar la protección no interrumpe
                el video de tus cámaras.

            </div>

        </section>

        {{-- ========================================== --}}
        {{-- ESTADO DE LAS CÁMARAS --}}
        {{-- ========================================== --}}

        <div class="grid grid-cols-3 gap-2 sm:gap-4">

            {{-- Total --}}

            <div
                class="flex flex-col items-center rounded-xl
                        border border-slate-200 bg-white
                        px-2 py-5 text-center
                        dark:border-zinc-800 dark:bg-zinc-900">

                <flux:icon.video-camera class="size-6 text-slate-500 dark:text-zinc-400" />

                <div class="mt-2 text-2xl font-semibold tabular-nums">

                    {{ $statistics['total'] }}

                </div>

                <div class="mt-1 text-xs text-slate-500">

                    Cámaras

                </div>

            </div>

            {{-- En línea --}}

            <div
                class="flex flex-col items-center rounded-xl
                        border border-slate-200 bg-white
                        px-2 py-5 text-center
                        dark:border-zinc-800 dark:bg-zinc-900">

                <flux:icon.signal class="size-6 text-emerald-500" />

                <div class="mt-2 text-2xl font-semibold tabular-nums">

                    {{ $statistics['online'] }}

                </div>

                <div class="mt-1 text-xs text-slate-500">

                    En línea

                </div>

            </div>

            {{-- Sin conexión --}}

            <div
                class="flex flex-col items-center rounded-xl
                        border border-slate-200 bg-white
                        px-2 py-5 text-center
                        dark:border-zinc-800 dark:bg-zinc-900">

                <flux:icon.signal-slash class="size-6 text-red-500" />

                <div class="mt-2 text-2xl font-semibold tabular-nums">

                    {{ $statistics['offline'] + $statistics['errors'] }}

                </div>

                <div class="mt-1 text-xs text-slate-500">

                    Sin conexión

                </div>

            </div>

        </div>

        @if ($statistics['unknown'] > 0)
            <div class="flex items-center gap-2 text-xs
                        text-slate-500 dark:text-zinc-400">

                <flux:icon.information-circle class="size-4 shrink-0" />

                {{ $statistics['unknown'] }}
                cámaras con estado pendiente de comprobar.

            </div>
        @endif

        {{-- ========================================== --}}
        {{-- ACCESOS RÁPIDOS --}}
        {{-- ========================================== --}}

        <section class="space-y-3">

            <h2 class="text-lg font-semibold">

                Accesos rápidos

            </h2>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

                @foreach ([
        [
            'label' => 'Mis cámaras',
            'description' => 'Ver en vivo',
            'icon' => 'video-camera',
            'route' => 'customer.cameras',
            'color' => 'bg-blue-500/10 text-blue-500',
        ],
        [
            'label' => 'Alertas',
            'description' => $statistics['events_today'] . ' eventos hoy',
            'icon' => 'bell',
            'route' => 'customer.events',
            'color' => 'bg-amber-500/10 text-amber-500',
        ],
        [
            'label' => 'Grabaciones',
            'description' => 'Consultar videos',
            'icon' => 'film',
            'route' => 'customer.recordings',
            'color' => 'bg-violet-500/10 text-violet-500',
        ],
        [
            'label' => 'Horarios',
            'description' => 'Mi protección',
            'icon' => 'calendar-days',
            'route' => 'customer.settings',
            'color' => 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
        ],
    ] as $item)
                    @php

                        $available = \Illuminate\Support\Facades\Route::has($item['route']);

                    @endphp

                    <a @if ($available) href="{{ route($item['route']) }}"
                            wire:navigate
                        @else
                            aria-disabled="true" @endif
                        @class([
                            'relative flex min-h-36 flex-col items-start justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4 transition dark:border-zinc-800 dark:bg-zinc-900',
                        
                            'hover:border-teal-500/50 hover:shadow-sm' => $available,
                        
                            'cursor-default opacity-60' => !$available,
                        ])>

                        <div @class([
                            'flex size-12 items-center justify-center rounded-xl',
                        
                            $item['color'],
                        ])>

                            <flux:icon :name="$item['icon']" class="size-6" />

                        </div>

                        <div>

                            <div class="font-semibold">

                                {{ $item['label'] }}

                            </div>

                            <div
                                class="mt-1 text-xs
                                        text-slate-500 dark:text-zinc-400">

                                {{ $available ? $item['description'] : 'Próximamente' }}

                            </div>

                        </div>

                        @if ($available)
                            <flux:icon.chevron-right class="absolute right-3 top-5 size-4 text-zinc-400" />
                        @endif

                    </a>
                @endforeach

            </div>

        </section>

        {{-- ========================================== --}}
        {{-- MIS CÁMARAS --}}
        {{-- ========================================== --}}

        <section class="space-y-3">

            <div class="flex items-center justify-between gap-3">

                <h2 class="text-lg font-semibold">

                    Mis cámaras

                </h2>

                @if (\Illuminate\Support\Facades\Route::has('customer.cameras'))
                    <a href="{{ route('customer.cameras') }}" wire:navigate
                        class="text-sm font-medium text-teal-700
                               dark:text-teal-400">

                        Ver todas

                    </a>
                @endif

            </div>

            <div
                class="overflow-hidden rounded-xl border
                        border-slate-200 bg-white
                        dark:border-zinc-800 dark:bg-zinc-900">

                <div class="divide-y divide-slate-100
                            dark:divide-zinc-800">

                    @forelse ($cameras->take(6) as $camera)
                        @php

                            $cameraStatus = $cameraProtection[$camera->id] ?? [];

                            $isProtected = $cameraStatus['protected'] ?? false;

                        @endphp

                        <div wire:key="customer-camera-{{ $camera->id }}" class="flex items-center gap-3 p-4">

                            <div
                                class="relative flex size-12 shrink-0
                                        items-center justify-center rounded-xl
                                        bg-slate-100 text-slate-500
                                        dark:bg-zinc-800 dark:text-zinc-400">

                                <flux:icon.video-camera class="size-6" />

                                <span @class([
                                    'absolute -bottom-0.5 -right-0.5 size-3 rounded-full ring-2 ring-white dark:ring-zinc-900',
                                
                                    'bg-emerald-500' => $camera->isOnline(),
                                
                                    'bg-red-500' => in_array($camera->status, ['offline', 'error']),
                                
                                    'bg-zinc-400' => $camera->status === 'unknown',
                                ])></span>

                            </div>

                            <div class="min-w-0 flex-1">

                                <div class="truncate text-sm font-semibold">

                                    {{ $camera->name }}

                                </div>

                                <div
                                    class="mt-1 truncate text-xs
                                            text-slate-500 dark:text-zinc-400">

                                    {{ $camera->status_label }}

                                    @if ($camera->location)
                                        · {{ $camera->location }}
                                    @endif

                                </div>

                            </div>

                            <div class="flex shrink-0 items-center gap-2"
                                title="{{ $cameraStatus['status_label'] ?? 'Sin protección' }}">

                                @if ($isProtected)
                                    <flux:icon.shield-check class="size-6 text-emerald-500" />
                                @elseif ($cameraStatus['enabled'] ?? false)
                                    <flux:icon.clock class="size-6 text-amber-500" />
                                @else
                                    <flux:icon.shield-exclamation class="size-6 text-zinc-400" />
                                @endif

                            </div>

                        </div>

                    @empty

                        <div class="px-4 py-10 text-center">

                            <flux:icon.video-camera-slash class="mx-auto mb-3 size-10 text-zinc-400" />

                            <div class="font-medium">

                                No hay cámaras disponibles

                            </div>

                            <div class="mt-1 text-sm text-slate-500">

                                Consultá con tu instalador.

                            </div>

                        </div>
                    @endforelse

                </div>

            </div>

        </section>

        {{-- ========================================== --}}
        {{-- ACTIVIDAD RECIENTE --}}
        {{-- ========================================== --}}

        <section class="space-y-3">

            <div class="flex items-center justify-between gap-3">

                <h2 class="text-lg font-semibold">

                    Actividad reciente

                </h2>

                @if (\Illuminate\Support\Facades\Route::has('customer.events'))
                    <a href="{{ route('customer.events') }}" wire:navigate
                        class="text-sm font-medium text-teal-700
                               dark:text-teal-400">

                        Ver todas

                    </a>
                @endif

            </div>

            <div
                class="overflow-hidden rounded-xl border
                        border-slate-200 bg-white
                        dark:border-zinc-800 dark:bg-zinc-900">

                <div class="divide-y divide-slate-100
                            dark:divide-zinc-800">

                    @forelse ($recentEvents as $event)
                        @php

                            $eventIcon = match ($event->type) {
                                'person' => 'user',
                                'vehicle' => 'truck',
                                'motion' => 'bolt',
                                'intrusion' => 'shield-exclamation',
                                'line_crossing' => 'arrows-right-left',
                                'device_offline' => 'signal-slash',
                                'device_online' => 'signal',
                                'video_loss' => 'video-camera-slash',
                                default => 'bell',
                            };

                        @endphp

                        <div wire:key="customer-event-{{ $event->id }}" class="flex items-center gap-3 p-4">

                            <div @class([
                                'flex size-12 shrink-0 items-center justify-center rounded-xl',
                            
                                'bg-red-500/10 text-red-500' => $event->severity === 'critical',
                            
                                'bg-amber-500/10 text-amber-500' => $event->severity === 'warning',
                            
                                'bg-blue-500/10 text-blue-500' => !in_array($event->severity, [
                                    'critical',
                                    'warning',
                                ]),
                            ])>

                                <flux:icon :name="$eventIcon" class="size-6" />

                            </div>

                            <div class="min-w-0 flex-1">

                                <div class="truncate text-sm font-semibold">

                                    {{ $event->type_label }}

                                </div>

                                <div
                                    class="mt-1 truncate text-xs
                                            text-slate-500 dark:text-zinc-400">

                                    {{ $event->camera?->name ?? ($event->device?->name ?? 'Instalación') }}

                                </div>

                            </div>

                            <div class="shrink-0 text-right">

                                <div class="text-xs font-medium">

                                    {{ $event->started_at?->copy()->setTimezone($timezone)->format('H:i') }}

                                </div>

                                <div class="mt-1 text-[11px] text-slate-500">

                                    {{ $event->started_at?->copy()->setTimezone($timezone)->format('d/m') }}

                                </div>

                            </div>

                        </div>

                    @empty

                        <div
                            class="flex flex-col items-center
                                    px-5 py-10 text-center">

                            <div
                                class="flex size-14 items-center
                                        justify-center rounded-full
                                        bg-slate-100 text-slate-400
                                        dark:bg-zinc-800">

                                <flux:icon.bell class="size-7" />

                            </div>

                            <div class="mt-4 font-medium">

                                No hay eventos recientes

                            </div>

                            <div
                                class="mt-1 text-sm
                                        text-slate-500 dark:text-zinc-400">

                                Las detecciones de tus cámaras
                                aparecerán aquí.

                            </div>

                        </div>
                    @endforelse

                </div>

            </div>

        </section>
    @else
        {{-- ========================================== --}}
        {{-- SIN INSTALACIONES --}}
        {{-- ========================================== --}}

        <div
            class="flex flex-col items-center rounded-2xl
                    border border-slate-200 bg-white
                    px-6 py-16 text-center
                    dark:border-zinc-800 dark:bg-zinc-900">

            <div
                class="flex size-20 items-center justify-center
                        rounded-full bg-slate-100 text-slate-400
                        dark:bg-zinc-800">

                <flux:icon.home class="size-10" />

            </div>

            <h2 class="mt-5 text-xl font-semibold">

                No hay una instalación seleccionada

            </h2>

            <p class="mt-2 max-w-sm text-sm leading-relaxed
                      text-slate-500 dark:text-zinc-400">

                Cuando tengas una instalación disponible,
                podrás consultar tus cámaras y administrar
                su protección desde aquí.

            </p>

        </div>

    @endif

</div>
