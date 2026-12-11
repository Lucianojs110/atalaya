<div class="space-y-5">

    {{-- Encabezado --}}

    <div>

        <h1 class="text-2xl font-semibold tracking-tight">
            Mis alertas
        </h1>

        <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">
            Consultá la actividad de tu instalación.
        </p>

    </div>

    {{-- Selector de instalación --}}

    @if ($sites->isNotEmpty())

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

                @if ($sites->count() > 1)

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
                @else
                    <div class="font-semibold">
                        {{ $currentSite?->name }}
                    </div>

                    <div class="mt-1 text-xs text-slate-500">
                        Mi instalación
                    </div>

                @endif

            </div>

        </div>

    @endif

    {{-- Mensajes --}}

    @if ($successMessage || $errorMessage)

        <div @class([
            'flex items-center gap-3 rounded-xl border p-4 text-sm',
        
            'border-emerald-500/20 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' => $successMessage,
        
            'border-red-500/20 bg-red-500/10 text-red-600 dark:text-red-400' => $errorMessage,
        ])>

            @if ($errorMessage)
                <flux:icon.exclamation-circle class="size-5 shrink-0" />
            @else
                <flux:icon.check-circle class="size-5 shrink-0" />
            @endif

            <span class="flex-1">
                {{ $errorMessage ?: $successMessage }}
            </span>

            <button type="button" wire:click="clearMessages" aria-label="Cerrar mensaje"
                class="flex size-9 items-center justify-center">

                <flux:icon.x-mark class="size-5" />

            </button>

        </div>

    @endif

    @if ($currentSite)

        {{-- ========================================== --}}
        {{-- INDICADORES --}}
        {{-- ========================================== --}}

        <div class="grid grid-cols-3 gap-2 sm:gap-4">

            @foreach ([
        [
            'label' => 'Hoy',
            'value' => $statistics['today'],
            'icon' => 'bell',
            'color' => 'text-blue-500',
        ],
        [
            'label' => 'Sin revisar',
            'value' => $statistics['unacknowledged'],
            'icon' => 'clock',
            'color' => 'text-amber-500',
        ],
        [
            'label' => 'Críticas hoy',
            'value' => $statistics['critical'],
            'icon' => 'shield-exclamation',
            'color' => 'text-red-500',
        ],
    ] as $stat)
                <div
                    class="flex flex-col items-center rounded-xl
                            border border-slate-200 bg-white
                            px-2 py-5 text-center
                            dark:border-zinc-800 dark:bg-zinc-900">

                    <flux:icon :name="$stat['icon']" class="size-6 {{ $stat['color'] }}" />

                    <div class="mt-2 text-2xl font-semibold tabular-nums">

                        {{ $stat['value'] }}

                    </div>

                    <div class="mt-1 text-xs text-slate-500 dark:text-zinc-400">

                        {{ $stat['label'] }}

                    </div>

                </div>
            @endforeach

        </div>

        {{-- ========================================== --}}
        {{-- FILTROS --}}
        {{-- ========================================== --}}

        <section x-data="{ expanded: false }"
            class="space-y-3 rounded-xl border border-slate-200
                   bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">

            {{-- Búsqueda --}}

            <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass"
                placeholder="Buscar eventos..." />

            {{-- Filtros principales --}}

            <div class="grid grid-cols-2 gap-3">

                <flux:select wire:model.live="period">

                    <flux:select.option value="today">
                        Hoy
                    </flux:select.option>

                    <flux:select.option value="yesterday">
                        Ayer
                    </flux:select.option>

                    <flux:select.option value="week">
                        Últimos 7 días
                    </flux:select.option>

                    <flux:select.option value="month">
                        Últimos 30 días
                    </flux:select.option>

                    <flux:select.option value="custom">
                        Elegir fechas
                    </flux:select.option>

                    <flux:select.option value="all">
                        Todo el historial
                    </flux:select.option>

                </flux:select>

                <flux:select wire:model.live="eventType">

                    <flux:select.option value="">
                        Todos los eventos
                    </flux:select.option>

                    @foreach ($eventTypes as $value => $label)
                        <flux:select.option value="{{ $value }}">
                            {{ $label }}
                        </flux:select.option>
                    @endforeach

                </flux:select>

            </div>

            {{-- Fechas personalizadas --}}

            @if ($period === 'custom')

                <div class="grid grid-cols-2 gap-3">

                    <flux:input type="date" label="Desde" wire:model.live="dateFrom" />

                    <flux:input type="date" label="Hasta" wire:model.live="dateTo" />

                </div>

                @if ($dateFrom && $dateTo && $dateFrom > $dateTo)
                    <p class="text-xs text-red-500">

                        La fecha final no puede ser anterior
                        a la fecha inicial.

                    </p>
                @endif

            @endif

            {{-- Mostrar filtros adicionales --}}

            <div class="flex items-center justify-between gap-2">

                <button type="button" x-on:click="expanded = !expanded"
                    class="flex min-h-10 items-center gap-2
                           text-sm font-medium text-slate-600
                           dark:text-zinc-300">

                    <flux:icon.funnel class="size-4" />

                    Más filtros

                    <flux:icon.chevron-down class="size-4 transition-transform"
                        x-bind:class="{ 'rotate-180': expanded }" />

                </button>

                <button type="button" wire:click="clearFilters"
                    class="min-h-10 text-sm font-medium
                           text-teal-700 dark:text-teal-400">

                    Limpiar

                </button>

            </div>

            {{-- Filtros adicionales --}}

            <div x-show="expanded" x-cloak x-transition class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                <flux:select label="Cámara" wire:model.live="cameraId">

                    <flux:select.option value="">
                        Todas las cámaras
                    </flux:select.option>

                    @foreach ($cameras as $camera)
                        <flux:select.option value="{{ $camera->id }}">

                            {{ $camera->name }}

                        </flux:select.option>
                    @endforeach

                </flux:select>

                <flux:select label="Importancia" wire:model.live="severity">

                    <flux:select.option value="">
                        Todas
                    </flux:select.option>

                    <flux:select.option value="info">
                        Información
                    </flux:select.option>

                    <flux:select.option value="warning">
                        Advertencia
                    </flux:select.option>

                    <flux:select.option value="critical">
                        Crítica
                    </flux:select.option>

                </flux:select>

            </div>

        </section>

        {{-- ========================================== --}}
        {{-- LISTADO DE EVENTOS --}}
        {{-- ========================================== --}}

        <section class="space-y-3">

            <div class="flex items-center justify-between gap-3">

                <h2 class="text-lg font-semibold">
                    Actividad
                </h2>

                <div class="flex items-center gap-2">

                    <span class="text-xs text-slate-500">

                        {{ $events->total() }} eventos

                    </span>

                    <button type="button" wire:click="$refresh" wire:loading.attr="disabled" title="Actualizar eventos"
                        aria-label="Actualizar eventos"
                        class="flex size-10 items-center justify-center
                               rounded-lg hover:bg-slate-200
                               dark:hover:bg-zinc-800">

                        <flux:icon.arrow-path class="size-5" wire:loading.class="animate-spin" wire:target="$refresh" />

                    </button>

                </div>

            </div>

            <div class="space-y-2">

                @php
                    $previousDate = null;
                @endphp

                @forelse ($events as $event)
                    @php

                        $eventDate = $event->started_at?->copy()->setTimezone($timezone);

                        $dateKey = $eventDate?->format('Y-m-d');

                        $reviewed = $event->acknowledged_at !== null;

                        $eventIcon = match ($event->type) {
                            'person' => 'user',
                            'vehicle' => 'truck',
                            'motion' => 'bolt',
                            'intrusion' => 'shield-exclamation',
                            'line_crossing' => 'arrows-right-left',
                            'tampering' => 'exclamation-triangle',
                            'device_offline' => 'signal-slash',
                            'device_online' => 'signal',
                            'video_loss' => 'video-camera-slash',
                            'storage_error' => 'circle-stack',
                            default => 'bell',
                        };

                    @endphp

                    {{-- Separador por día --}}

                    @if ($dateKey !== $previousDate)
                        <div
                            class="px-1 pb-1 pt-3 text-xs font-semibold
                                    uppercase tracking-wide text-slate-500
                                    dark:text-zinc-400">

                            @if ($eventDate?->isToday())
                                Hoy
                            @elseif ($eventDate?->isYesterday())
                                Ayer
                            @else
                                {{ $eventDate?->locale('es')->translatedFormat('l d \d\e F') }}
                            @endif

                        </div>

                        @php
                            $previousDate = $dateKey;
                        @endphp
                    @endif

                    {{-- Tarjeta del evento --}}

                    <button type="button" wire:key="customer-event-{{ $event->id }}"
                        wire:click="openEvent({{ $event->id }})"
                        class="flex w-full items-center gap-3 rounded-xl
                               border border-slate-200 bg-white p-4
                               text-left transition
                               hover:border-teal-500/50
                               dark:border-zinc-800 dark:bg-zinc-900">

                        {{-- Icono --}}

                        <div @class([
                            'flex size-14 shrink-0 items-center justify-center rounded-xl',
                        
                            'bg-red-500/10 text-red-500' => $event->severity === 'critical',
                        
                            'bg-amber-500/10 text-amber-500' => $event->severity === 'warning',
                        
                            'bg-blue-500/10 text-blue-500' => !in_array($event->severity, [
                                'critical',
                                'warning',
                            ]),
                        ])>

                            <flux:icon :name="$eventIcon" class="size-7" />

                        </div>

                        {{-- Información --}}

                        <div class="min-w-0 flex-1">

                            <div class="flex items-center gap-2">

                                @if (!$reviewed)
                                    <span
                                        class="size-2 shrink-0
                                                 rounded-full bg-teal-500">
                                    </span>
                                @endif

                                <span class="truncate text-sm font-semibold">

                                    {{ $event->type_label }}

                                </span>

                            </div>

                            <div
                                class="mt-1 truncate text-xs
                                        text-slate-500 dark:text-zinc-400">

                                {{ $event->camera?->name ?? ($event->device?->name ?? 'Instalación') }}

                            </div>

                            <div class="mt-2 flex flex-wrap items-center gap-2">

                                @if ($event->snapshot_path)
                                    <span
                                        class="inline-flex items-center
                                                 gap-1 text-xs text-slate-500">

                                        <flux:icon.photo class="size-4" />

                                        Imagen

                                    </span>
                                @endif

                                @if ($reviewed)
                                    <span
                                        class="inline-flex items-center
                                                 gap-1 text-xs text-emerald-600
                                                 dark:text-emerald-400">

                                        <flux:icon.check class="size-4" />

                                        Revisado

                                    </span>
                                @endif

                            </div>

                        </div>

                        {{-- Hora --}}

                        <div class="shrink-0 text-right">

                            <div class="text-sm font-medium tabular-nums">

                                {{ $eventDate?->format('H:i') }}

                            </div>

                            @if ($event->severity === 'critical')
                                <div class="mt-1 text-xs text-red-500">

                                    Crítica

                                </div>
                            @endif

                        </div>

                        <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-400" />

                    </button>

                @empty

                    <div
                        class="flex flex-col items-center rounded-xl
                                border border-slate-200 bg-white
                                px-5 py-14 text-center
                                dark:border-zinc-800 dark:bg-zinc-900">

                        <div
                            class="flex size-20 items-center
                                    justify-center rounded-full
                                    bg-slate-100 text-slate-400
                                    dark:bg-zinc-800">

                            <flux:icon.bell class="size-10" />

                        </div>

                        <h3 class="mt-5 text-lg font-semibold">

                            No hay eventos

                        </h3>

                        <p
                            class="mt-2 max-w-sm text-sm
                                  text-slate-500 dark:text-zinc-400">

                            No encontramos alertas para el período
                            y los filtros seleccionados.

                        </p>

                        <flux:button class="mt-5" variant="ghost" wire:click="clearFilters">

                            Limpiar filtros

                        </flux:button>

                    </div>
                @endforelse

            </div>

            {{-- Paginación --}}

            @if ($events->hasPages())
                <div class="pt-3">

                    {{ $events->links() }}

                </div>
            @endif

        </section>
    @else
        {{-- Sin instalaciones --}}

        <div
            class="flex flex-col items-center rounded-xl
                    border border-slate-200 bg-white
                    px-5 py-16 text-center
                    dark:border-zinc-800 dark:bg-zinc-900">

            <flux:icon.home class="size-12 text-zinc-400" />

            <h2 class="mt-5 text-lg font-semibold">

                No hay instalaciones disponibles

            </h2>

            <p class="mt-2 text-sm text-slate-500 dark:text-zinc-400">

                Cuando tengas una instalación asignada,
                podrás consultar sus alertas desde aquí.

            </p>

        </div>

    @endif

    {{-- ========================================== --}}
    {{-- MODAL DE DETALLE --}}
    {{-- ========================================== --}}

    <flux:modal wire:model.self="showEventModal" class="w-full max-w-lg">

        @if ($selectedEvent)

            @php

                $eventDate = $selectedEvent->started_at?->copy()->setTimezone($timezone);

                $endedDate = $selectedEvent->ended_at?->copy()->setTimezone($timezone);

                $reviewed = $selectedEvent->acknowledged_at !== null;

            @endphp

            <div class="space-y-5">

                {{-- Encabezado del modal --}}

                <div class="flex items-start gap-3 pr-5">

                    <div @class([
                        'flex size-14 shrink-0 items-center justify-center rounded-xl',
                    
                        'bg-red-500/10 text-red-500' => $selectedEvent->severity === 'critical',
                    
                        'bg-amber-500/10 text-amber-500' => $selectedEvent->severity === 'warning',
                    
                        'bg-blue-500/10 text-blue-500' => !in_array($selectedEvent->severity, [
                            'critical',
                            'warning',
                        ]),
                    ])>

                        <flux:icon.bell-alert class="size-7" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <flux:heading size="lg">

                            {{ $selectedEvent->type_label }}

                        </flux:heading>

                        <flux:text class="mt-1">

                            {{ $selectedEvent->camera?->name ?? ($selectedEvent->device?->name ?? 'Instalación') }}

                        </flux:text>

                    </div>

                </div>

                {{-- ========================================== --}}
                {{-- CAPTURA DEL EVENTO --}}
                {{-- ========================================== --}}

                <div
                    class="flex aspect-video flex-col items-center
                            justify-center gap-3 rounded-xl
                            bg-slate-100 text-slate-400
                            dark:bg-zinc-800">

                    <flux:icon.photo class="size-12" />

                    <div class="px-4 text-center text-sm">

                        @if ($selectedEvent->snapshot_path)
                            Captura registrada

                            <div class="mt-1 text-xs">

                                Visualización pendiente de habilitar.

                            </div>
                        @else
                            No hay una captura disponible
                        @endif

                    </div>

                </div>

                {{-- ========================================== --}}
                {{-- INFORMACIÓN DEL EVENTO --}}
                {{-- ========================================== --}}

                <div class="grid grid-cols-2 gap-3">

                    <div class="rounded-xl bg-slate-50 p-3
                                dark:bg-zinc-800">

                        <div class="text-xs text-slate-500">

                            Fecha

                        </div>

                        <div class="mt-1 text-sm font-semibold">

                            {{ $eventDate?->format('d/m/Y') ?? '—' }}

                        </div>

                    </div>

                    <div class="rounded-xl bg-slate-50 p-3
                                dark:bg-zinc-800">

                        <div class="text-xs text-slate-500">

                            Hora de inicio

                        </div>

                        <div class="mt-1 text-sm font-semibold">

                            {{ $eventDate?->format('H:i:s') ?? '—' }}

                        </div>

                    </div>

                    <div class="rounded-xl bg-slate-50 p-3
                                dark:bg-zinc-800">

                        <div class="text-xs text-slate-500">

                            Importancia

                        </div>

                        <div @class([
                            'mt-1 text-sm font-semibold',
                        
                            'text-red-500' => $selectedEvent->severity === 'critical',
                        
                            'text-amber-500' => $selectedEvent->severity === 'warning',
                        
                            'text-blue-500' => $selectedEvent->severity === 'info',
                        ])>

                            {{ $selectedEvent->severity_label }}

                        </div>

                    </div>

                    <div class="rounded-xl bg-slate-50 p-3
                                dark:bg-zinc-800">

                        <div class="text-xs text-slate-500">

                            Estado

                        </div>

                        <div class="mt-1 text-sm font-semibold">

                            {{ $selectedEvent->status_label }}

                        </div>

                    </div>

                    @if ($endedDate)
                        <div class="rounded-xl bg-slate-50 p-3
                                    dark:bg-zinc-800">

                            <div class="text-xs text-slate-500">

                                Finalización

                            </div>

                            <div class="mt-1 text-sm font-semibold">

                                {{ $endedDate->format('d/m H:i:s') }}

                            </div>

                        </div>

                        <div class="rounded-xl bg-slate-50 p-3
                                    dark:bg-zinc-800">

                            <div class="text-xs text-slate-500">

                                Duración

                            </div>

                            <div class="mt-1 text-sm font-semibold">

                                {{ round($selectedEvent->duration_seconds ?? 0) }} s

                            </div>

                        </div>
                    @endif

                </div>

                {{-- Descripción --}}

                @if ($selectedEvent->description)
                    <div>

                        <div class="mb-2 text-sm font-semibold">

                            Descripción

                        </div>

                        <p
                            class="whitespace-pre-line break-words
                                  text-sm leading-relaxed
                                  text-slate-600 dark:text-zinc-300">

                            {{ $selectedEvent->description }}

                        </p>

                    </div>
                @endif

                {{-- ========================================== --}}
                {{-- GRABACIONES RELACIONADAS --}}
                {{-- ========================================== --}}

                <section class="space-y-3">

                    <div class="flex items-center justify-between">

                        <h3 class="font-semibold">

                            Grabaciones relacionadas

                        </h3>

                        <span class="text-xs text-slate-500">

                            {{ $relatedRecordings->count() }} videos

                        </span>

                    </div>

                    @forelse ($relatedRecordings as $recording)
                        <div wire:key="event-recording-{{ $recording->id }}"
                            class="flex items-center gap-3 rounded-xl
                                   border border-slate-200 p-3
                                   dark:border-zinc-700">

                            <div
                                class="flex size-12 shrink-0 items-center
                                        justify-center rounded-lg
                                        bg-teal-500/10 text-teal-600
                                        dark:text-teal-400">

                                <flux:icon.film class="size-6" />

                            </div>

                            <div class="min-w-0 flex-1">

                                <div class="text-sm font-medium">

                                    {{ $recording->type === 'event' ? 'Grabación del evento' : 'Grabación relacionada' }}

                                </div>

                                <div class="mt-1 text-xs text-slate-500">

                                    {{ $recording->started_at?->copy()->setTimezone($timezone)->format('d/m H:i:s') }}

                                    @if ($recording->duration_label)
                                        · {{ $recording->duration_label }}
                                    @endif

                                </div>

                            </div>

                            <flux:icon.check-circle class="size-5 text-emerald-500" />

                        </div>

                    @empty

                        <div
                            class="rounded-xl bg-slate-50 p-5
                                    text-center text-sm text-slate-500
                                    dark:bg-zinc-800">

                            <flux:icon.film class="mx-auto mb-2 size-7 text-zinc-400" />

                            No hay grabaciones relacionadas disponibles.

                        </div>
                    @endforelse

                    @if ($relatedRecordings->isNotEmpty())
                        <p class="text-xs text-slate-500">

                            La reproducción se habilitará desde
                            el módulo de grabaciones.

                        </p>
                    @endif

                </section>

                {{-- ========================================== --}}
                {{-- RECONOCIMIENTO --}}
                {{-- ========================================== --}}

                @if ($reviewed)
                    <div
                        class="flex items-center gap-3 rounded-xl
                                bg-emerald-500/10 p-4
                                text-emerald-600 dark:text-emerald-400">

                        <flux:icon.check-circle class="size-6 shrink-0" />

                        <div>

                            <div class="text-sm font-semibold">

                                Evento revisado

                            </div>

                            <div class="mt-1 text-xs">

                                {{ $selectedEvent->acknowledged_at?->copy()->setTimezone($timezone)->format('d/m/Y H:i') }}

                            </div>

                        </div>

                    </div>
                @elseif ($canAcknowledgeEvent)
                    <button type="button" wire:click="acknowledgeEvent({{ $selectedEvent->id }})"
                        wire:loading.attr="disabled" wire:target="acknowledgeEvent"
                        class="flex min-h-14 w-full items-center
                               justify-center gap-2 rounded-xl
                               bg-teal-700 px-4 py-3 font-semibold
                               text-white transition
                               hover:bg-teal-800 disabled:opacity-50">

                        <flux:icon.check-circle class="size-6" />

                        Marcar como revisado

                    </button>
                @endif

                {{-- Cerrar --}}

                <flux:button variant="ghost" class="w-full" wire:click="closeEvent">

                    Cerrar

                </flux:button>

            </div>
        @else
            <div class="py-10 text-center">

                <flux:icon.bell class="mx-auto mb-3 size-10 text-zinc-400" />

                <flux:text>

                    El evento no está disponible.

                </flux:text>

                <flux:button class="mt-4" wire:click="closeEvent">

                    Cerrar

                </flux:button>

            </div>

        @endif

    </flux:modal>

</div>
