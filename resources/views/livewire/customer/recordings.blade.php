<div class="space-y-4 sm:space-y-5">

    {{-- ========================================== --}}
    {{-- ENCABEZADO --}}
    {{-- ========================================== --}}

    <div>

        <flux:heading size="xl">
            Mis grabaciones
        </flux:heading>

        <flux:text class="mt-1 hidden sm:block">
            Consultá y reproducí los videos de tus cámaras.
        </flux:text>

    </div>

    {{-- ========================================== --}}
    {{-- ESTADÍSTICAS --}}
    {{-- ========================================== --}}

    <div class="grid grid-cols-4 gap-1.5 sm:gap-3">

        @foreach ([['Hoy', 'today', 'film', 'text-teal-500'], ['Eventos', 'events_today', 'bell', 'text-blue-500'], ['Total', 'total', 'circle-stack', 'text-indigo-500'], ['Protegidas', 'protected', 'lock-closed', 'text-amber-500']] as [$label, $key, $icon, $color])
            <div
                class="min-w-0 rounded-xl border border-slate-200
                        bg-white p-2 sm:p-4
                        dark:border-zinc-700 dark:bg-zinc-900">

                <div class="flex flex-col items-center gap-1
                            sm:flex-row sm:justify-between">

                    <flux:icon :name="$icon" class="size-4 sm:order-last sm:size-5 {{ $color }}" />

                    <span
                        class="truncate text-[10px] text-slate-500
                                 sm:text-xs dark:text-zinc-400">

                        {{ $label }}

                    </span>

                </div>

                <div
                    class="mt-1 text-center text-xl font-semibold
                            tabular-nums sm:mt-2 sm:text-left sm:text-2xl">

                    {{ $statistics[$key] ?? 0 }}

                </div>

            </div>
        @endforeach

    </div>

    {{-- ========================================== --}}
    {{-- FILTROS --}}
    {{-- ========================================== --}}

    <section x-data="{ filtersOpen: false }"
        class="rounded-xl border border-slate-200 bg-white
               dark:border-zinc-700 dark:bg-zinc-900">

        {{-- Encabezado de filtros --}}

        <div class="flex items-center justify-between gap-2
                    px-3 py-2 sm:px-4 sm:py-3">

            <button type="button" x-on:click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen"
                class="flex min-w-0 flex-1 items-center gap-2
                       py-1 text-left sm:cursor-default">

                <flux:icon.funnel class="size-5 shrink-0 text-slate-400" />

                <span class="text-sm font-semibold">
                    Filtros
                </span>

                <span class="min-w-0 truncate text-xs
                             text-slate-400 sm:hidden">

                    @switch($period)
                        @case('today')
                            Hoy
                        @break

                        @case('yesterday')
                            Ayer
                        @break

                        @case('week')
                            Últimos 7 días
                        @break

                        @case('month')
                            Últimos 30 días
                        @break

                        @case('custom')
                            Personalizado
                        @break

                        @default
                            Todas las fechas
                    @endswitch

                </span>

                <span class="ml-auto sm:hidden">

                    <flux:icon.chevron-down class="size-4 text-slate-400 transition-transform"
                        x-bind:class="{ 'rotate-180': filtersOpen }" />

                </span>

            </button>

            <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="clearFilters"
                aria-label="Limpiar filtros">

                <span class="hidden sm:inline">
                    Limpiar
                </span>

            </flux:button>

        </div>

        {{-- Contenido desplegable --}}

        <div x-bind:class="filtersOpen ? 'block' : 'hidden'"
            class="hidden space-y-3 border-t border-slate-200
                   p-3 sm:block sm:space-y-4 sm:p-4
                   dark:border-zinc-700">

            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">

                <flux:select label="Instalación" wire:model.live="siteId">

                    <option value="">
                        Seleccionar
                    </option>

                    @foreach ($sites as $site)
                        <option value="{{ $site->id }}">
                            {{ $site->name }}
                        </option>
                    @endforeach

                </flux:select>

                <flux:select label="Cámara" wire:model.live="cameraId">

                    <option value="">
                        Todas
                    </option>

                    @foreach ($cameras as $camera)
                        <option value="{{ $camera->id }}">
                            {{ $camera->name }}
                        </option>
                    @endforeach

                </flux:select>

                <flux:select label="Tipo" wire:model.live="recordingType">

                    <option value="">
                        Todos
                    </option>

                    @foreach ($recordingTypes as $type => $label)
                        <option value="{{ $type }}">
                            {{ $label }}
                        </option>
                    @endforeach

                </flux:select>

                <flux:select label="Período" wire:model.live="period">

                    <option value="today">
                        Hoy
                    </option>

                    <option value="yesterday">
                        Ayer
                    </option>

                    <option value="week">
                        Últimos 7 días
                    </option>

                    <option value="month">
                        Últimos 30 días
                    </option>

                    <option value="custom">
                        Personalizado
                    </option>

                    <option value="all">
                        Todas las fechas
                    </option>

                </flux:select>

            </div>

            {{-- Fechas personalizadas --}}

            @if ($period === 'custom')
                <div class="grid grid-cols-2 gap-3">

                    <div class="min-w-0">

                        <flux:input type="date" label="Desde" wire:model.live="dateFrom" />

                    </div>

                    <div class="min-w-0">

                        <flux:input type="date" label="Hasta" wire:model.live="dateTo" />

                    </div>

                </div>
            @endif

            {{-- Buscador --}}

            <flux:input icon="magnifying-glass" placeholder="Buscar cámara..."
                wire:model.live.debounce.400ms="search" />

            {{-- Cerrar filtros en móvil --}}

            <button type="button" x-on:click="filtersOpen = false"
                class="flex min-h-10 w-full items-center
                       justify-center gap-2 rounded-lg
                       bg-teal-600/10 text-sm font-semibold
                       text-teal-700 dark:text-teal-400 sm:hidden">

                <flux:icon.check class="size-4" />

                Ver grabaciones

            </button>

        </div>

    </section>

    {{-- ========================================== --}}
    {{-- ENCABEZADO DE RESULTADOS --}}
    {{-- ========================================== --}}

    <div class="flex items-center justify-between gap-2">

        <div class="min-w-0">

            <div class="text-sm font-semibold sm:text-lg">
                Grabaciones disponibles
            </div>

            <div class="mt-0.5 text-xs text-slate-500
                        dark:text-zinc-400">

                {{ $recordings->total() }}

                {{ $recordings->total() === 1 ? 'grabación encontrada' : 'grabaciones encontradas' }}

            </div>

        </div>

        <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" aria-label="Actualizar grabaciones" />

    </div>

    {{-- ========================================== --}}
    {{-- LISTADO DE GRABACIONES --}}
    {{-- ========================================== --}}

    <div
        class="grid grid-cols-2 gap-2
                sm:gap-3 lg:grid-cols-3
                xl:grid-cols-4 2xl:grid-cols-5">

        @forelse ($recordings as $recording)

            @php

                $thumbnail = $thumbnailUrls[$recording->id] ?? null;

                $typeLabel = $recordingTypes[$recording->type] ?? 'Grabación';

                $shortTypeLabel = match ($recording->type) {
                    'event' => 'Evento',
                    'manual' => 'Manual',
                    'continuous' => 'Continua',
                    'scheduled' => 'Programada',
                    default => 'Grabación',
                };

                $startedAt = $recording->started_at?->copy()->setTimezone($timezone);

                $isEvent = $recording->type === 'event';

                $durationSeconds = (int) floor(($recording->duration_ms ?? 0) / 1000);

                $shortDuration =
                    $durationSeconds >= 3600 ? gmdate('H:i:s', $durationSeconds) : gmdate('i:s', $durationSeconds);
            @endphp

            <article wire:key="recording-{{ $recording->id }}"
                class="min-w-0 overflow-hidden rounded-xl border
                       border-slate-200 bg-white transition
                       hover:border-teal-500/50
                       dark:border-zinc-700 dark:bg-zinc-900">

                {{-- ====================================== --}}
                {{-- MINIATURA --}}
                {{-- ====================================== --}}

                <button type="button" wire:click="openRecording({{ $recording->id }})"
                    class="group relative block aspect-video w-full
                           overflow-hidden bg-zinc-950"
                    aria-label="Reproducir grabación de {{ $recording->camera?->name ?? 'cámara' }}">

                    @if ($thumbnail)
                        <img src="{{ $thumbnail }}" alt="Vista previa de la grabación" loading="lazy"
                            decoding="async"
                            class="absolute inset-0 size-full object-cover
                                   transition duration-300
                                   group-hover:scale-105">
                    @else
                        <div
                            class="absolute inset-0 flex items-center
                                    justify-center text-zinc-700">

                            <flux:icon.video-camera class="size-10 sm:size-16" />

                        </div>
                    @endif

                    {{-- Degradado inferior --}}

                    <div
                        class="pointer-events-none absolute inset-0
                                bg-gradient-to-t from-black/50
                                via-transparent to-transparent">
                    </div>

                    {{-- Tipo de grabación --}}

                    <div class="absolute left-1.5 top-1.5
                                sm:left-2 sm:top-2">

                        <span @class([
                            'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[9px] font-medium text-white sm:px-2 sm:py-1 sm:text-xs',
                        
                            'bg-blue-600/90' => $isEvent,
                        
                            'bg-black/60' => !$isEvent,
                        ])>

                            @if ($isEvent)
                                <flux:icon.bell class="size-3 shrink-0" />
                            @else
                                <flux:icon.film class="size-3 shrink-0" />
                            @endif

                            {{ $shortTypeLabel }}

                        </span>

                    </div>

                    {{-- Botón de reproducción --}}

                    <div class="absolute inset-0 flex items-center
                                justify-center">

                        <div
                            class="flex size-9 items-center
                                    justify-center rounded-full
                                    border border-white/30
                                    bg-black/25 text-white
                                    backdrop-blur-sm transition
                                    group-hover:scale-110
                                    group-hover:bg-teal-600
                                    sm:size-14">

                            <flux:icon.play class="ml-0.5 size-5 sm:ml-1 sm:size-7" />

                        </div>

                    </div>

                    {{-- Duración --}}

                    <span
                        class="absolute bottom-1.5 right-1.5
                                 rounded bg-black/80 px-1.5 py-0.5
                                 text-[10px] font-semibold text-white
                                 tabular-nums sm:bottom-2 sm:right-2
                                 sm:text-xs">

                        {{ $recording->duration_ms !== null ? $shortDuration : '--:--' }}

                    </span>

                    {{-- Grabación protegida --}}

                    @if ($recording->is_protected)
                        <span
                            class="absolute right-1.5 top-1.5
                                     rounded-md bg-amber-500/90
                                     p-1 text-white sm:right-2
                                     sm:top-2 sm:p-1.5">

                            <flux:icon.lock-closed class="size-3 sm:size-4" />

                        </span>
                    @endif

                </button>

                {{-- ====================================== --}}
                {{-- INFORMACIÓN DE LA GRABACIÓN --}}
                {{-- ====================================== --}}

                <div class="space-y-1.5 p-2
                            sm:space-y-3 sm:p-3">

                    {{-- Nombre y estado --}}

                    <div class="flex items-center gap-1.5">

                        <button type="button" wire:click="openRecording({{ $recording->id }})"
                            class="min-w-0 flex-1 truncate text-left
                                   text-xs font-semibold sm:text-sm">

                            {{ $recording->camera?->name ?? 'Cámara' }}

                        </button>

                        <span title="Disponible" aria-label="Disponible"
                            class="flex shrink-0 items-center gap-1
                                   text-[10px] text-emerald-600
                                   dark:text-emerald-400">

                            <span
                                class="size-1.5 shrink-0
                                         rounded-full bg-emerald-500">
                            </span>

                            <span class="hidden sm:inline">
                                Disponible
                            </span>

                        </span>

                    </div>

                    {{-- Fecha y hora --}}

                    <div
                        class="flex flex-wrap items-center gap-x-1
                                text-[10px] leading-relaxed
                                text-slate-500 dark:text-zinc-400
                                sm:text-xs">

                        <span>

                            {{ $startedAt?->format('d/m/Y') }}

                        </span>

                        <span class="text-slate-300
                                     dark:text-zinc-600">
                            ·
                        </span>

                        <span class="tabular-nums">

                            {{ $startedAt?->format('H:i:s') }}

                        </span>

                    </div>

                    {{-- Datos técnicos: solo pantallas grandes --}}

                    <div
                        class="hidden flex-wrap items-center gap-1.5
                                text-xs text-slate-500
                                dark:text-zinc-400 sm:flex">

                        @if ($recording->resolution)
                            <span
                                class="rounded-md bg-slate-100
                                         px-2 py-1 dark:bg-zinc-800">

                                {{ $recording->resolution }}

                            </span>
                        @endif

                        @if ($recording->video_codec)
                            <span
                                class="rounded-md bg-slate-100
                                         px-2 py-1 dark:bg-zinc-800">

                                {{ match ($recording->video_codec) {
                                    'hevc' => 'H.265',
                                    'h264' => 'H.264',
                                    default => strtoupper($recording->video_codec),
                                } }}

                            </span>
                        @endif

                        <span
                            class="rounded-md bg-slate-100
                                     px-2 py-1 dark:bg-zinc-800">

                            {{ number_format($recording->size_mb, 2, ',', '.') }}
                            MB

                        </span>

                    </div>

                    {{-- Botón inferior: oculto en celulares --}}

                    <button type="button" wire:click="openRecording({{ $recording->id }})"
                        class="hidden min-h-10 w-full items-center
                               justify-center gap-2 rounded-lg
                               bg-teal-600/10 text-xs font-semibold
                               text-teal-700 transition
                               hover:bg-teal-600/20
                               dark:text-teal-400 sm:flex">

                        <flux:icon.play class="size-4" />

                        Reproducir

                    </button>

                </div>

            </article>

        @empty

            {{-- ====================================== --}}
            {{-- SIN GRABACIONES --}}
            {{-- ====================================== --}}

            <div
                class="col-span-full rounded-xl border
                        border-dashed border-slate-300
                        bg-white px-5 py-12 text-center
                        dark:border-zinc-700 dark:bg-zinc-900
                        sm:py-16">

                <div
                    class="mx-auto mb-4 flex size-16 items-center
                            justify-center rounded-full
                            bg-slate-100 dark:bg-zinc-800
                            sm:size-20">

                    <flux:icon.film class="size-8 text-zinc-400 sm:size-10" />

                </div>

                <flux:heading size="lg">

                    No hay grabaciones

                </flux:heading>

                <flux:text class="mx-auto mt-2 max-w-sm">

                    No encontramos grabaciones para los filtros
                    seleccionados. Probá cambiando la fecha
                    o seleccionando otra cámara.

                </flux:text>

                <flux:button class="mt-5" variant="outline" wire:click="clearFilters">

                    Limpiar filtros

                </flux:button>

            </div>
        @endforelse

    </div>

    {{-- ========================================== --}}
    {{-- PAGINACIÓN --}}
    {{-- ========================================== --}}

    @if ($recordings->hasPages())
        <div class="pt-2">

            {{ $recordings->links() }}

        </div>
    @endif

    {{-- ========================================== --}}
    {{-- MODAL DE REPRODUCCIÓN --}}
    {{-- ========================================== --}}

    <flux:modal wire:model.self="showRecordingModal" class="w-full max-w-4xl !p-3 sm:!p-6">

        @if ($selectedRecording)

            @php

                $selectedStartedAt = $selectedRecording->started_at?->copy()->setTimezone($timezone);

                $selectedEndedAt = $selectedRecording->ended_at?->copy()->setTimezone($timezone);

            @endphp

            <div wire:key="recording-player-{{ $selectedRecording->id }}" class="space-y-4 sm:space-y-5">

                {{-- ====================================== --}}
                {{-- ENCABEZADO DEL MODAL --}}
                {{-- ====================================== --}}

                <div class="flex items-center gap-3 pr-6">

                    <div
                        class="flex size-10 shrink-0 items-center
                                justify-center rounded-xl
                                bg-teal-500/10 text-teal-600
                                dark:text-teal-400 sm:size-12">

                        <flux:icon.film class="size-6 sm:size-7" />

                    </div>

                    <div class="min-w-0">

                        <flux:heading size="lg">

                            {{ $selectedRecording->camera?->name ?? 'Grabación' }}

                        </flux:heading>

                        <flux:text class="mt-0.5">

                            {{ $selectedStartedAt?->format('d/m/Y H:i:s') }}

                        </flux:text>

                    </div>

                </div>

                {{-- ====================================== --}}
                {{-- REPRODUCTOR --}}
                {{-- ====================================== --}}

                <div class="overflow-hidden rounded-xl bg-black">

                    @if ($playbackUrl)

                        <div x-data="{
                            playbackError: false,
                        
                            destroy() {
                                if (this.$refs.player) {
                                    this.$refs.player.pause();
                                }
                            }
                        }" class="relative">

                            <video wire:ignore x-ref="player" x-on:error="playbackError = true"
                                x-on:playing="playbackError = false" controls playsinline preload="metadata"
                                class="aspect-video w-full bg-black"
                                @if ($selectedThumbnailUrl) poster="{{ $selectedThumbnailUrl }}" @endif
                                src="{{ $playbackUrl }}"></video>

                            {{-- Error de reproducción --}}

                            <div x-show="playbackError" x-cloak
                                class="space-y-2 border-t
                                       border-zinc-800 p-4
                                       text-center text-sm
                                       text-zinc-300">

                                <flux:icon.exclamation-circle class="mx-auto size-7 text-amber-500" />

                                <div class="font-semibold text-white">

                                    No se pudo reproducir el video

                                </div>

                                <p class="text-xs">

                                    Es posible que el navegador no sea
                                    compatible con el formato del video
                                    o que el archivo no esté disponible.

                                </p>

                                @if ($downloadUrl)
                                    <a href="{{ $downloadUrl }}"
                                        class="inline-flex items-center
                                               gap-2 rounded-lg
                                               bg-white/10 px-4 py-2
                                               text-white">

                                        <flux:icon.arrow-down-tray class="size-4" />

                                        Descargar video

                                    </a>
                                @endif

                            </div>

                        </div>
                    @else
                        <div
                            class="flex aspect-video flex-col
                                    items-center justify-center
                                    gap-3 text-zinc-400">

                            <flux:icon.video-camera-slash class="size-12" />

                            Video no disponible

                        </div>

                    @endif

                </div>

                {{-- ====================================== --}}
                {{-- INFORMACIÓN TÉCNICA --}}
                {{-- ====================================== --}}

                <div class="grid grid-cols-4 gap-1.5 sm:gap-3">

                    @foreach ([['Duración', $selectedRecording->duration_label ?? '-'], ['Resolución', $selectedRecording->resolution ?? '-'], ['Tamaño', number_format($selectedRecording->size_mb, 2, ',', '.') . ' MB'], ['FPS', $selectedRecording->fps ?? '-']] as [$label, $value])
                        <div
                            class="min-w-0 rounded-lg
                                    bg-slate-100 p-2
                                    dark:bg-zinc-800
                                    sm:rounded-xl sm:p-3">

                            <div
                                class="text-[10px] text-slate-500
                                        dark:text-zinc-400
                                        sm:text-xs">

                                {{ $label }}

                            </div>

                            <div
                                class="mt-1 break-words
                                        text-[10px] font-semibold
                                        tabular-nums sm:text-sm">

                                {{ $value }}

                            </div>

                        </div>
                    @endforeach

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

                            Detalles de la grabación

                        </span>

                        <flux:icon.chevron-down
                            class="size-4 text-slate-400
                                   transition-transform"
                            x-bind:class="{
                                'rotate-180': detailsOpen
                            }" />

                    </button>

                    <div x-show="detailsOpen" x-collapse x-cloak
                        class="divide-y divide-slate-200
                               border-t border-slate-200
                               dark:divide-zinc-700
                               dark:border-zinc-700">

                        @foreach ([
        ['Tipo', $recordingTypes[$selectedRecording->type] ?? '-'],
        ['Inicio', $selectedStartedAt?->format('d/m/Y H:i:s') ?? '-'],
        ['Finalización', $selectedEndedAt?->format('d/m/Y H:i:s') ?? '-'],
        ['Formato', strtoupper($selectedRecording->container ?? '-')],
        [
            'Codec',
            match ($selectedRecording->video_codec) {
                'hevc' => 'H.265 / HEVC',
                'h264' => 'H.264',
                default => $selectedRecording->video_codec ?? '-',
            },
        ],
        ['Audio', $selectedRecording->has_audio ? 'Sí' : 'No'],
    ] as [$label, $value])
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

                    </div>

                </section>

                {{-- ====================================== --}}
                {{-- ACCIONES --}}
                {{-- ====================================== --}}

                <div
                    class="flex items-center justify-end gap-2
                            border-t border-slate-200 pt-3
                            dark:border-zinc-700">

                    <button type="button" wire:click="closeRecording"
                        class="flex min-h-11 flex-1 items-center
                               justify-center rounded-lg border
                               border-slate-200 px-4 text-sm
                               font-semibold transition
                               hover:bg-slate-100
                               dark:border-zinc-700
                               dark:hover:bg-zinc-800 sm:flex-none">

                        Cerrar

                    </button>

                    @if ($downloadUrl)
                        <a href="{{ $downloadUrl }}"
                            class="inline-flex min-h-11 flex-1
                                   items-center justify-center
                                   gap-2 rounded-lg bg-teal-700
                                   px-4 text-sm font-semibold
                                   text-white transition
                                   hover:bg-teal-800 sm:flex-none">

                            <flux:icon.arrow-down-tray class="size-5" />

                            Descargar

                        </a>
                    @endif

                </div>

            </div>

        @endif

    </flux:modal>

</div>
