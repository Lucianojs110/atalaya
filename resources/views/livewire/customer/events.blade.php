<div class="space-y-4 sm:space-y-5">

    {{-- ========================================== --}}
    {{-- ENCABEZADO --}}
    {{-- ========================================== --}}

    <div>
        <flux:heading size="xl">
            Mis alertas
        </flux:heading>

        <flux:text class="mt-1 hidden sm:block">
            Consultá la actividad de tu instalación.
        </flux:text>
    </div>

    {{-- ========================================== --}}
    {{-- SELECTOR DE INSTALACIÓN --}}
    {{-- ========================================== --}}

    @if ($sites->isNotEmpty())

        <div
            class="flex items-center gap-3 rounded-xl border
                    border-slate-200 bg-white p-3
                    dark:border-zinc-700 dark:bg-zinc-900
                    sm:p-4">

            <div
                class="flex size-10 shrink-0 items-center
                        justify-center rounded-xl bg-slate-100
                        text-slate-600 dark:bg-zinc-800
                        dark:text-zinc-300 sm:size-12">

                <flux:icon.home class="size-5 sm:size-6" />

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
                    <div class="truncate text-sm font-semibold sm:text-base">
                        {{ $currentSite?->name }}
                    </div>

                    <div class="mt-0.5 text-xs text-slate-500
                                dark:text-zinc-400">
                        Mi instalación
                    </div>

                @endif

            </div>

        </div>

    @endif

    {{-- ========================================== --}}
    {{-- MENSAJES --}}
    {{-- ========================================== --}}

    @if ($successMessage || $errorMessage)

        <div @class([
            'flex items-center gap-3 rounded-xl border p-3 text-sm',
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
        {{-- ESTADÍSTICAS INTERACTIVAS --}}
        {{-- ========================================== --}}

        <div class="grid grid-cols-4 gap-1.5 sm:gap-3">

            @foreach ([['Hoy', 'today', 'bell', 'text-teal-500'], ['Sin revisar', 'unacknowledged', 'clock', 'text-amber-500'], ['Críticas', 'critical', 'shield-exclamation', 'text-red-500'], ['Personas', 'persons', 'user', 'text-blue-500']] as [$label, $key, $icon, $color])
                @php

                    $isActive = match ($key) {
                        'today' => $activeFiltersCount === 0,

                        'unacknowledged' => $period === 'all' &&
                            $acknowledgement === 'unacknowledged' &&
                            $activeFiltersCount === 2,

                        'critical' => $period === 'today' && $severity === 'critical' && $activeFiltersCount === 1,

                        'persons' => $period === 'today' && $eventType === 'person' && $activeFiltersCount === 1,

                        default => false,
                    };

                @endphp

                <button type="button" wire:key="event-statistic-{{ $key }}"
                    wire:click="filterByStatistic('{{ $key }}')" wire:loading.attr="disabled"
                    aria-pressed="{{ $isActive ? 'true' : 'false' }}" @class([
                        'min-w-0 rounded-xl border p-2 text-left transition sm:p-4',
                        'border-teal-500 bg-teal-50 dark:border-teal-500 dark:bg-teal-500/10' => $isActive,
                        'border-slate-200 bg-white hover:border-teal-500/50 dark:border-zinc-700 dark:bg-zinc-900' => !$isActive,
                    ])>

                    <div
                        class="flex flex-col items-center gap-1
                                sm:flex-row sm:justify-between">

                        <flux:icon :name="$icon" class="size-4 sm:order-last sm:size-5 {{ $color }}" />

                        <span
                            class="truncate text-[10px]
                                     text-slate-500 dark:text-zinc-400
                                     sm:text-xs">

                            {{ $label }}

                        </span>

                    </div>

                    <div
                        class="mt-1 text-center text-xl
                                font-semibold tabular-nums
                                sm:mt-2 sm:text-left sm:text-2xl">

                        {{ $statistics[$key] ?? 0 }}

                    </div>

                </button>
            @endforeach

        </div>

        {{-- ========================================== --}}
        {{-- FILTROS DESPLEGABLES --}}
        {{-- ========================================== --}}

        <section wire:key="event-filters" x-data="{ filtersOpen: false }"
            class="overflow-hidden rounded-xl border
                   border-slate-200 bg-white
                   dark:border-zinc-700 dark:bg-zinc-900">

            {{-- Encabezado --}}

            <div class="flex items-center justify-between
                        gap-2 px-3 py-3 sm:px-4">

                <button type="button" x-on:click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen"
                    aria-controls="event-filter-content"
                    class="flex min-w-0 flex-1 items-center
                           gap-3 text-left">

                    <div
                        class="flex size-9 shrink-0 items-center
                                justify-center rounded-lg
                                bg-slate-100 text-slate-600
                                dark:bg-zinc-800 dark:text-zinc-300">

                        <flux:icon.funnel class="size-5" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="flex items-center gap-2">

                            <span class="text-sm font-semibold">

                                Filtros de alertas

                            </span>

                            @if ($activeFiltersCount > 0)
                                <span
                                    class="inline-flex min-w-5
                                             items-center justify-center
                                             rounded-full bg-teal-600
                                             px-1.5 py-0.5 text-[10px]
                                             font-semibold text-white">

                                    {{ $activeFiltersCount }}

                                </span>
                            @endif

                        </div>

                        <div class="mt-0.5 truncate text-[11px]
                                   text-slate-500 dark:text-zinc-400
                                   sm:text-xs"
                            title="{{ $filtersSummary }}">

                            {{ $filtersSummary }}

                        </div>

                    </div>

                    <flux:icon.chevron-down
                        class="size-5 shrink-0 text-slate-400
                               transition-transform"
                        x-bind:class="{ 'rotate-180': filtersOpen }" />

                </button>

                <div class="shrink-0 border-l border-slate-200
                            pl-2 dark:border-zinc-700">

                    <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="clearFilters"
                        aria-label="Limpiar filtros" title="Limpiar filtros">

                        <span class="hidden sm:inline">
                            Limpiar
                        </span>

                    </flux:button>

                </div>

            </div>

            {{-- ====================================== --}}
            {{-- CONTENIDO DE FILTROS --}}
            {{-- ====================================== --}}

            <div id="event-filter-content" x-show="filtersOpen" x-collapse x-cloak style="display: none;"
                class="border-t border-slate-200
                       dark:border-zinc-700">

                <div class="space-y-4 p-3 sm:p-4">

                    {{-- ================================== --}}
                    {{-- PERÍODOS RÁPIDOS --}}
                    {{-- ================================== --}}

                    <div class="space-y-2">

                        <div
                            class="text-xs font-medium
                                    text-slate-500 dark:text-zinc-400">

                            Período de búsqueda

                        </div>

                        <div class="flex flex-wrap gap-1.5 sm:gap-2">

                            @foreach ([
        'today' => 'Hoy',
        'yesterday' => 'Ayer',
        'week' => '7 días',
        'month' => '30 días',
        'all' => 'Todas',
        'custom' => 'Personalizado',
    ] as $value => $label)
                                <button type="button" wire:key="event-period-{{ $value }}"
                                    wire:click="$set('period', '{{ $value }}')"
                                    aria-pressed="{{ $period === $value ? 'true' : 'false' }}"
                                    @class([
                                        'inline-flex min-h-9 items-center justify-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition sm:text-sm',
                                        'border-teal-600 bg-teal-600 text-white' => $period === $value,
                                        'border-slate-200 bg-white text-slate-600 hover:bg-slate-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700' =>
                                            $period !== $value,
                                    ])>

                                    @if ($value === 'custom')
                                        <flux:icon.calendar class="size-4" />
                                    @endif

                                    {{ $label }}

                                </button>
                            @endforeach

                        </div>

                    </div>

                    {{-- ================================== --}}
                    {{-- FECHAS PERSONALIZADAS --}}
                    {{-- ================================== --}}

                    @if ($period === 'custom')

                        <div class="grid grid-cols-2 gap-3">

                            <div class="min-w-0">

                                <flux:input type="date" label="Fecha desde" wire:model.live="dateFrom" />

                            </div>

                            <div class="min-w-0">

                                <flux:input type="date" label="Fecha hasta" wire:model.live="dateTo"
                                    :min="$dateFrom ? : null" />

                            </div>

                        </div>

                        @if ($dateFrom && $dateTo && $dateFrom > $dateTo)
                            <div
                                class="rounded-lg bg-red-500/10
                                        px-3 py-2 text-xs
                                        text-red-600 dark:text-red-400">

                                La fecha final no puede ser anterior
                                a la fecha inicial.

                            </div>
                        @endif

                    @endif

                    {{-- ================================== --}}
                    {{-- CÁMARA, TIPO, IMPORTANCIA Y ESTADO --}}
                    {{-- ================================== --}}

                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

                        <div class="min-w-0">

                            <flux:select label="Cámara" wire:model.live="cameraId">

                                <flux:select.option value="">
                                    Todas
                                </flux:select.option>

                                @foreach ($cameras as $camera)
                                    <flux:select.option value="{{ $camera->id }}">
                                        {{ $camera->name }}
                                    </flux:select.option>
                                @endforeach

                            </flux:select>

                        </div>

                        <div class="min-w-0">

                            <flux:select label="Tipo de evento" wire:model.live="eventType">

                                <flux:select.option value="">
                                    Todos
                                </flux:select.option>

                                @foreach ($eventTypes as $value => $label)
                                    <flux:select.option value="{{ $value }}">
                                        {{ $label }}
                                    </flux:select.option>
                                @endforeach

                            </flux:select>

                        </div>

                        <div class="min-w-0">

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

                        <div class="min-w-0">

                            <flux:select label="Estado de revisión" wire:model.live="acknowledgement">

                                <flux:select.option value="">
                                    Todos
                                </flux:select.option>

                                <flux:select.option value="unacknowledged">
                                    Sin revisar
                                </flux:select.option>

                                <flux:select.option value="acknowledged">
                                    Revisados
                                </flux:select.option>

                            </flux:select>

                        </div>

                    </div>

                    {{-- ================================== --}}
                    {{-- RANGO HORARIO --}}
                    {{-- ================================== --}}

                    <div
                        class="space-y-3 rounded-xl border
                                border-slate-200 bg-slate-50
                                p-3 dark:border-zinc-700
                                dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.clock
                                class="size-5 shrink-0 text-teal-600
                                       dark:text-teal-400" />

                            <div class="min-w-0 flex-1">

                                <div class="text-sm font-semibold">

                                    Rango horario

                                </div>

                                <div
                                    class="text-[11px] text-slate-500
                                            dark:text-zinc-400">

                                    Opcional · Hora de inicio del evento

                                </div>

                            </div>

                            @if ($timeFrom !== '' || $timeTo !== '')
                                <button type="button" wire:click="clearTimeFilter"
                                    class="shrink-0 text-xs font-medium
                                           text-teal-600 hover:underline
                                           dark:text-teal-400">

                                    Limpiar

                                </button>
                            @endif

                        </div>

                        <div class="grid grid-cols-2 gap-3">

                            <div class="min-w-0">

                                <flux:input type="time" label="Hora desde" wire:model.live="timeFrom"
                                    step="60" />

                            </div>

                            <div class="min-w-0">

                                <flux:input type="time" label="Hora hasta" wire:model.live="timeTo"
                                    step="60" />

                            </div>

                        </div>

                        @if ($timeFrom !== '' && $timeTo !== '' && $timeFrom > $timeTo)
                            <div
                                class="flex items-start gap-2
                                        rounded-lg bg-blue-500/10
                                        px-3 py-2 text-xs
                                        text-blue-700 dark:text-blue-400">

                                <flux:icon.information-circle class="size-4 shrink-0" />

                                <span>

                                    El horario seleccionado atraviesa
                                    la medianoche.

                                </span>

                            </div>
                        @endif

                        <div class="text-[11px] text-slate-500
                                    dark:text-zinc-400">

                            Zona horaria: {{ $timezone }}

                        </div>

                    </div>

                    {{-- ================================== --}}
                    {{-- BUSCADOR Y ORDENAMIENTO --}}
                    {{-- ================================== --}}

                    <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">

                        <flux:input label="Buscar" icon="magnifying-glass" placeholder="Buscar eventos o cámaras..."
                            wire:model.live.debounce.400ms="search" />

                        <flux:select label="Ordenar por" wire:model.live="sortDirection">

                            <flux:select.option value="desc">
                                Más recientes
                            </flux:select.option>

                            <flux:select.option value="asc">
                                Más antiguos
                            </flux:select.option>

                        </flux:select>

                    </div>

                    {{-- ================================== --}}
                    {{-- ACCIONES --}}
                    {{-- ================================== --}}

                    <div
                        class="flex items-center gap-2
                                border-t border-slate-200 pt-3
                                dark:border-zinc-700">

                        <button type="button" wire:click="clearFilters"
                            class="flex min-h-11 flex-1 items-center
                                   justify-center gap-2 rounded-lg
                                   border border-slate-200 px-4
                                   text-sm font-medium transition
                                   hover:bg-slate-100
                                   dark:border-zinc-700
                                   dark:hover:bg-zinc-800
                                   sm:flex-none">

                            <flux:icon.arrow-path class="size-4" />

                            Limpiar

                        </button>

                        <button type="button" x-on:click="filtersOpen = false"
                            class="flex min-h-11 flex-1 items-center
                                   justify-center gap-2 rounded-lg
                                   bg-teal-700 px-4 text-sm
                                   font-semibold text-white transition
                                   hover:bg-teal-800 sm:flex-none">

                            <flux:icon.check class="size-4" />

                            Ver alertas

                        </button>

                    </div>

                </div>

            </div>

        </section>

        {{-- ========================================== --}}
        {{-- ENCABEZADO DE RESULTADOS --}}
        {{-- ========================================== --}}

        <div id="events-results" class="flex scroll-mt-20 items-center
                   justify-between gap-2">

            <div class="min-w-0">

                <div class="text-sm font-semibold sm:text-lg">

                    Actividad

                </div>

                <div class="mt-0.5 text-xs text-slate-500
                            dark:text-zinc-400">

                    {{ number_format($events->total(), 0, ',', '.') }}

                    {{ $events->total() === 1 ? 'evento encontrado' : 'eventos encontrados' }}

                </div>

            </div>

            <div class="flex items-center gap-2">

                <div wire:loading.delay class="text-teal-600 dark:text-teal-400">

                    <flux:icon.arrow-path class="size-5 animate-spin" />

                </div>

                <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" aria-label="Actualizar eventos"
                    title="Actualizar eventos" />

            </div>

        </div>

        {{-- ========================================== --}}
        {{-- LISTADO DE EVENTOS --}}
        {{-- ========================================== --}}

        <section class="space-y-2" wire:loading.class.delay="opacity-60">

            @php

                $previousDate = null;

                $todayDate = now($timezone)->toDateString();

                $yesterdayDate = now($timezone)->subDay()->toDateString();

            @endphp

            @forelse ($events as $event)
                @php

                    $eventDate = $event->started_at?->copy()->setTimezone($timezone);

                    $dateKey = $eventDate?->format('Y-m-d') ?? 'unknown';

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

                {{-- ====================================== --}}
                {{-- SEPARADOR POR DÍA --}}
                {{-- ====================================== --}}

                @if ($dateKey !== $previousDate)
                    <div wire:key="event-date-{{ $dateKey }}"
                        class="flex items-center gap-3
                               px-1 pb-1 pt-3 text-xs
                               font-semibold uppercase
                               tracking-wide text-slate-500
                               dark:text-zinc-400">

                        <span class="shrink-0">

                            @if ($dateKey === $todayDate)
                                Hoy
                            @elseif ($dateKey === $yesterdayDate)
                                Ayer
                            @else
                                {{ $eventDate?->locale('es')->translatedFormat('l d \d\e F \d\e Y') ?? 'Sin fecha' }}
                            @endif

                        </span>

                        <div class="h-px flex-1 bg-slate-200
                                    dark:bg-zinc-800">
                        </div>

                    </div>

                    @php

                        $previousDate = $dateKey;

                    @endphp
                @endif

                {{-- ====================================== --}}
                {{-- TARJETA DEL EVENTO --}}
                {{-- ====================================== --}}

                <button type="button" wire:key="customer-event-{{ $event->id }}"
                    wire:click="openEvent({{ $event->id }})"
                    class="flex w-full items-center gap-3
                           rounded-xl border border-slate-200
                           bg-white p-3 text-left transition
                           hover:border-teal-500/50
                           dark:border-zinc-700
                           dark:bg-zinc-900 sm:p-4">

                    {{-- Icono --}}

                    <div @class([
                        'flex size-11 shrink-0 items-center justify-center rounded-xl sm:size-14',
                        'bg-red-500/10 text-red-500' => $event->severity === 'critical',
                        'bg-amber-500/10 text-amber-500' => $event->severity === 'warning',
                        'bg-blue-500/10 text-blue-500' => !in_array($event->severity, [
                            'critical',
                            'warning',
                        ]),
                    ])>

                        <flux:icon :name="$eventIcon" class="size-6 sm:size-7" />

                    </div>

                    {{-- Información --}}

                    <div class="min-w-0 flex-1">

                        <div class="flex items-center gap-2">

                            @if (!$reviewed)
                                <span
                                    class="size-2 shrink-0
                                           rounded-full bg-teal-500"
                                    title="Sin revisar">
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

                        @if ($event->snapshot_path || $reviewed)
                            <div
                                class="mt-1.5 flex flex-wrap
                                        items-center gap-2">

                                @if ($event->snapshot_path)
                                    <span
                                        class="inline-flex items-center
                                                 gap-1 text-[10px]
                                                 text-slate-500
                                                 dark:text-zinc-400
                                                 sm:text-xs">

                                        <flux:icon.photo class="size-3.5" />

                                        Imagen

                                    </span>
                                @endif

                                @if ($reviewed)
                                    <span
                                        class="inline-flex items-center
                                                 gap-1 text-[10px]
                                                 text-emerald-600
                                                 dark:text-emerald-400
                                                 sm:text-xs">

                                        <flux:icon.check class="size-3.5" />

                                        Revisado

                                    </span>
                                @endif

                            </div>
                        @endif

                    </div>

                    {{-- Hora e importancia --}}

                    <div class="shrink-0 text-right">

                        <div class="text-xs font-semibold
                                    tabular-nums sm:text-sm">

                            {{ $eventDate?->format('H:i:s') ?? '--:--' }}

                        </div>

                        @if ($event->severity === 'critical')
                            <div
                                class="mt-1 text-[10px]
                                        text-red-500 sm:text-xs">

                                Crítica

                            </div>
                        @elseif ($event->severity === 'warning')
                            <div
                                class="mt-1 text-[10px]
                                        text-amber-500 sm:text-xs">

                                Advertencia

                            </div>
                        @endif

                    </div>

                    <flux:icon.chevron-right class="size-4 shrink-0 text-zinc-400" />

                </button>

            @empty

                {{-- ====================================== --}}
                {{-- SIN EVENTOS --}}
                {{-- ====================================== --}}

                <div
                    class="rounded-xl border border-dashed
                            border-slate-300 bg-white
                            px-5 py-12 text-center
                            dark:border-zinc-700
                            dark:bg-zinc-900 sm:py-16">

                    <div
                        class="mx-auto mb-4 flex size-16
                                items-center justify-center
                                rounded-full bg-slate-100
                                dark:bg-zinc-800 sm:size-20">

                        <flux:icon.bell class="size-8 text-zinc-400 sm:size-10" />

                    </div>

                    <flux:heading size="lg">

                        No hay eventos

                    </flux:heading>

                    <flux:text class="mx-auto mt-2 max-w-sm">

                        No encontramos alertas para los filtros
                        seleccionados. Probá cambiando la fecha,
                        el horario o seleccionando otra cámara.

                    </flux:text>

                    <flux:button class="mt-5" variant="outline" wire:click="clearFilters">

                        Limpiar filtros

                    </flux:button>

                </div>
            @endforelse

        </section>

        {{-- ========================================== --}}
        {{-- PAGINACIÓN PERSONALIZADA --}}
        {{-- ========================================== --}}

        @if ($events->hasPages())

            @php

                $currentPage = $events->currentPage();

                $lastPage = $events->lastPage();

                $firstVisiblePage = max(1, min($currentPage - 1, $lastPage - 3));

                $lastVisiblePage = min($lastPage, $firstVisiblePage + 3);

            @endphp

            <nav aria-label="Paginación de eventos" x-data="{
                scrollToResults() {
                    document.getElementById('events-results')
                        ?.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                }
            }"
                class="space-y-3 rounded-xl border
                       border-slate-200 bg-white p-3
                       dark:border-zinc-700
                       dark:bg-zinc-900 sm:p-4">

                {{-- Cantidad de resultados --}}

                <div class="text-center text-xs
                            text-slate-500 dark:text-zinc-400">

                    Mostrando

                    <span class="font-semibold text-slate-700
                                 dark:text-zinc-200">

                        {{ $events->firstItem() }}
                        -
                        {{ $events->lastItem() }}

                    </span>

                    de

                    <span class="font-semibold text-slate-700
                                 dark:text-zinc-200">

                        {{ number_format($events->total(), 0, ',', '.') }}

                    </span>

                    eventos

                </div>

                {{-- Botones de navegación --}}

                <div class="flex flex-wrap items-center
                            justify-center gap-1.5 sm:gap-2">

                    {{-- Primera página --}}

                    <button type="button" x-on:click="await $wire.gotoPage(1); scrollToResults()"
                        wire:loading.attr="disabled" @disabled($events->onFirstPage()) aria-label="Primera página"
                        title="Primera página"
                        class="hidden size-10 items-center
                               justify-center rounded-lg border
                               border-slate-200 bg-white
                               text-slate-600 transition
                               hover:bg-slate-100
                               disabled:cursor-not-allowed
                               disabled:opacity-30
                               dark:border-zinc-700
                               dark:bg-zinc-800 dark:text-zinc-200
                               dark:hover:bg-zinc-700 sm:flex">

                        <flux:icon.chevron-double-left class="size-4" />

                    </button>

                    {{-- Página anterior --}}

                    <button type="button" x-on:click="await $wire.previousPage(); scrollToResults()"
                        wire:loading.attr="disabled" @disabled($events->onFirstPage()) aria-label="Página anterior"
                        title="Anterior"
                        class="flex size-10 items-center
                               justify-center rounded-lg border
                               border-slate-200 bg-white
                               text-slate-600 transition
                               hover:bg-slate-100
                               disabled:cursor-not-allowed
                               disabled:opacity-30
                               dark:border-zinc-700
                               dark:bg-zinc-800 dark:text-zinc-200
                               dark:hover:bg-zinc-700">

                        <flux:icon.chevron-left class="size-5" />

                    </button>

                    {{-- Páginas numeradas --}}

                    @for ($page = $firstVisiblePage; $page <= $lastVisiblePage; $page++)
                        <button type="button" wire:key="events-page-{{ $page }}"
                            x-on:click="await $wire.gotoPage({{ $page }}); scrollToResults()"
                            wire:loading.attr="disabled" aria-label="Página {{ $page }}"
                            @if ($page === $currentPage) aria-current="page" @endif @class([
                                'flex size-10 items-center justify-center rounded-lg border text-sm font-semibold tabular-nums transition',
                                'border-teal-600 bg-teal-600 text-white' => $page === $currentPage,
                                'border-slate-200 bg-white text-slate-700 hover:bg-slate-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700' =>
                                    $page !== $currentPage,
                            ])>

                            {{ $page }}

                        </button>
                    @endfor

                    {{-- Página siguiente --}}

                    <button type="button" x-on:click="await $wire.nextPage(); scrollToResults()"
                        wire:loading.attr="disabled" @disabled(!$events->hasMorePages()) aria-label="Página siguiente"
                        title="Siguiente"
                        class="flex size-10 items-center
                               justify-center rounded-lg border
                               border-slate-200 bg-white
                               text-slate-600 transition
                               hover:bg-slate-100
                               disabled:cursor-not-allowed
                               disabled:opacity-30
                               dark:border-zinc-700
                               dark:bg-zinc-800 dark:text-zinc-200
                               dark:hover:bg-zinc-700">

                        <flux:icon.chevron-right class="size-5" />

                    </button>

                    {{-- Última página --}}

                    <button type="button" x-on:click="await $wire.gotoPage({{ $lastPage }}); scrollToResults()"
                        wire:loading.attr="disabled" @disabled(!$events->hasMorePages()) aria-label="Última página"
                        title="Última página"
                        class="hidden size-10 items-center
                               justify-center rounded-lg border
                               border-slate-200 bg-white
                               text-slate-600 transition
                               hover:bg-slate-100
                               disabled:cursor-not-allowed
                               disabled:opacity-30
                               dark:border-zinc-700
                               dark:bg-zinc-800 dark:text-zinc-200
                               dark:hover:bg-zinc-700 sm:flex">

                        <flux:icon.chevron-double-right class="size-4" />

                    </button>

                </div>

                <div
                    class="text-center text-xs tabular-nums
                            text-slate-500 dark:text-zinc-400">

                    Página {{ $currentPage }} de {{ $lastPage }}

                </div>

            </nav>

        @endif
    @else
        {{-- ========================================== --}}
        {{-- SIN INSTALACIONES --}}
        {{-- ========================================== --}}

        <div
            class="flex flex-col items-center rounded-xl
                    border border-slate-200 bg-white
                    px-5 py-16 text-center
                    dark:border-zinc-700 dark:bg-zinc-900">

            <flux:icon.home class="size-12 text-zinc-400" />

            <h2 class="mt-5 text-lg font-semibold">

                @if ($sites->isNotEmpty())
                    Seleccioná una instalación
                @else
                    No hay instalaciones disponibles
                @endif

            </h2>

            <p class="mt-2 text-sm text-slate-500 dark:text-zinc-400">

                @if ($sites->isNotEmpty())
                    Elegí una instalación para consultar sus alertas.
                @else
                    Cuando tengas una instalación asignada,
                    podrás consultar sus alertas desde aquí.
                @endif

            </p>

        </div>

    @endif

    {{-- ========================================== --}}
    {{-- MODAL DE DETALLE --}}
    {{-- ========================================== --}}

    <flux:modal wire:model.self="showEventModal" class="w-full max-w-2xl !p-3 sm:!p-6">

        @if ($selectedEvent)

            @php

                $eventDate = $selectedEvent->started_at?->copy()->setTimezone($timezone);

                $endedDate = $selectedEvent->ended_at?->copy()->setTimezone($timezone);

                $reviewed = $selectedEvent->acknowledged_at !== null;

            @endphp

            <div wire:key="event-detail-{{ $selectedEvent->id }}" class="space-y-4 sm:space-y-5">

                {{-- ====================================== --}}
                {{-- ENCABEZADO DEL MODAL --}}
                {{-- ====================================== --}}

                <div class="flex items-start gap-3 pr-6">

                    <div @class([
                        'flex size-12 shrink-0 items-center justify-center rounded-xl sm:size-14',
                        'bg-red-500/10 text-red-500' => $selectedEvent->severity === 'critical',
                        'bg-amber-500/10 text-amber-500' => $selectedEvent->severity === 'warning',
                        'bg-blue-500/10 text-blue-500' => !in_array($selectedEvent->severity, [
                            'critical',
                            'warning',
                        ]),
                    ])>

                        <flux:icon.bell-alert class="size-6 sm:size-7" />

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

                {{-- ====================================== --}}
                {{-- VIDEO DEL EVENTO --}}
                {{-- ====================================== --}}

                @include('livewire.customer.event-video')

                {{-- ====================================== --}}
                {{-- INFORMACIÓN PRINCIPAL --}}
                {{-- ====================================== --}}

                <div class="grid grid-cols-2 gap-2 sm:gap-3">

                    <div class="rounded-xl bg-slate-100
                                p-3 dark:bg-zinc-800">

                        <div class="text-xs text-slate-500
                                    dark:text-zinc-400">

                            Fecha

                        </div>

                        <div class="mt-1 text-sm font-semibold">

                            {{ $eventDate?->format('d/m/Y') ?? '—' }}

                        </div>

                    </div>

                    <div class="rounded-xl bg-slate-100
                                p-3 dark:bg-zinc-800">

                        <div class="text-xs text-slate-500
                                    dark:text-zinc-400">

                            Hora de inicio

                        </div>

                        <div class="mt-1 text-sm font-semibold tabular-nums">

                            {{ $eventDate?->format('H:i:s') ?? '—' }}

                        </div>

                    </div>

                    <div class="rounded-xl bg-slate-100
                                p-3 dark:bg-zinc-800">

                        <div class="text-xs text-slate-500
                                    dark:text-zinc-400">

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

                    <div class="rounded-xl bg-slate-100
                                p-3 dark:bg-zinc-800">

                        <div class="text-xs text-slate-500
                                    dark:text-zinc-400">

                            Estado

                        </div>

                        <div class="mt-1 text-sm font-semibold">

                            {{ $selectedEvent->status_label }}

                        </div>

                    </div>

                </div>

                {{-- ====================================== --}}
                {{-- DETALLES DESPLEGABLES --}}
                {{-- ====================================== --}}

                <section x-data="{ detailsOpen: false }"
                    class="overflow-hidden rounded-xl border
                           border-slate-200 dark:border-zinc-700">

                    <button type="button" x-on:click="detailsOpen = !detailsOpen" x-bind:aria-expanded="detailsOpen"
                        class="flex min-h-11 w-full items-center
                               gap-2 px-3 py-2 text-left
                               text-sm font-semibold">

                        <flux:icon.information-circle class="size-5 text-slate-400" />

                        <span class="flex-1">

                            Detalles del evento

                        </span>

                        <flux:icon.chevron-down
                            class="size-4 text-slate-400
                                   transition-transform"
                            x-bind:class="{ 'rotate-180': detailsOpen }" />

                    </button>

                    <div x-show="detailsOpen" x-collapse x-cloak style="display: none;"
                        class="divide-y divide-slate-200
                               border-t border-slate-200
                               dark:divide-zinc-700
                               dark:border-zinc-700">

                        @foreach ([['Tipo', $selectedEvent->type_label], ['Inicio', $eventDate?->format('d/m/Y H:i:s') ?? '—'], ['Finalización', $endedDate?->format('d/m/Y H:i:s') ?? '—'], ['Duración', $endedDate ? round($selectedEvent->duration_seconds ?? 0) . ' s' : '—'], ['Importancia', $selectedEvent->severity_label], ['Estado', $selectedEvent->status_label], ['Revisado', $reviewed ? 'Sí' : 'No']] as [$label, $value])
                            <div
                                class="flex items-center
                                        justify-between gap-3
                                        px-3 py-2.5 text-xs
                                        sm:px-4 sm:py-3 sm:text-sm">

                                <span
                                    class="text-slate-500
                                             dark:text-zinc-400">

                                    {{ $label }}

                                </span>

                                <span class="text-right font-medium">

                                    {{ $value }}

                                </span>

                            </div>
                        @endforeach

                        @if ($selectedEvent->description)
                            <div class="space-y-2 p-3 sm:p-4">

                                <div class="text-sm font-semibold">

                                    Descripción

                                </div>

                                <p
                                    class="whitespace-pre-line break-words
                                          text-sm leading-relaxed
                                          text-slate-600
                                          dark:text-zinc-300">

                                    {{ $selectedEvent->description }}

                                </p>

                            </div>
                        @endif

                    </div>

                </section>

                {{-- ====================================== --}}
                {{-- RECONOCIMIENTO DEL EVENTO --}}
                {{-- ====================================== --}}

                @if ($reviewed)
                    <div
                        class="flex items-center gap-3
                                rounded-xl bg-emerald-500/10
                                p-3 text-emerald-600
                                dark:text-emerald-400 sm:p-4">

                        <flux:icon.check-circle class="size-6 shrink-0" />

                        <div class="min-w-0 flex-1">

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
                        class="flex min-h-12 w-full items-center
                               justify-center gap-2 rounded-xl
                               bg-teal-700 px-4 py-3
                               text-sm font-semibold text-white
                               transition hover:bg-teal-800
                               disabled:opacity-50">

                        <flux:icon.check-circle class="size-5" wire:loading.remove wire:target="acknowledgeEvent" />

                        <flux:icon.arrow-path class="size-5 animate-spin" wire:loading
                            wire:target="acknowledgeEvent" />

                        Marcar como revisado

                    </button>
                @endif

                {{-- ====================================== --}}
                {{-- CERRAR MODAL --}}
                {{-- ====================================== --}}

                <div
                    class="flex justify-end border-t
                            border-slate-200 pt-3
                            dark:border-zinc-700">

                    <button type="button" wire:click="closeEvent"
                        class="flex min-h-11 w-full items-center
                               justify-center rounded-lg border
                               border-slate-200 px-5
                               text-sm font-semibold transition
                               hover:bg-slate-100
                               dark:border-zinc-700
                               dark:hover:bg-zinc-800
                               sm:w-auto">

                        Cerrar

                    </button>

                </div>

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
