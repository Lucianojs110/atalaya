<div class="space-y-5">

    {{-- Encabezado --}}
    <div>
        <flux:heading size="xl">
            Mis grabaciones
        </flux:heading>

        <flux:text class="mt-1">
            Consultá y reproducí los videos de tus cámaras.
        </flux:text>
    </div>

    {{-- Estadísticas --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

        @foreach ([['Hoy', 'today', 'film', 'text-teal-500'], ['Eventos de hoy', 'events_today', 'bell', 'text-blue-500'], ['Total disponibles', 'total', 'circle-stack', 'text-indigo-500'], ['Protegidas', 'protected', 'lock-closed', 'text-amber-500']] as [$label, $key, $icon, $color])
            <div
                class="rounded-xl border border-slate-200 bg-white p-4
                        dark:border-zinc-700 dark:bg-zinc-900">

                <div class="flex items-center justify-between gap-2">

                    <span class="text-xs text-slate-500 dark:text-zinc-400">
                        {{ $label }}
                    </span>

                    <flux:icon :name="$icon" class="size-5 {{ $color }}" />

                </div>

                <div class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ $statistics[$key] ?? 0 }}
                </div>

            </div>
        @endforeach

    </div>

    {{-- Filtros --}}
    <section
        class="space-y-4 rounded-xl border border-slate-200
                    bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">

        <div class="flex items-center justify-between">

            <div class="flex items-center gap-2">
                <flux:icon.funnel class="size-5 text-slate-400" />
                <flux:heading>Filtros</flux:heading>
            </div>

            <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="clearFilters">
                Limpiar
            </flux:button>

        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

            <flux:select label="Instalación" wire:model.live="siteId">
                <option value="">Seleccionar instalación</option>

                @foreach ($sites as $site)
                    <option value="{{ $site->id }}">
                        {{ $site->name }}
                    </option>
                @endforeach

            </flux:select>

            <flux:select label="Cámara" wire:model.live="cameraId">
                <option value="">Todas las cámaras</option>

                @foreach ($cameras as $camera)
                    <option value="{{ $camera->id }}">
                        {{ $camera->name }}
                    </option>
                @endforeach

            </flux:select>

            <flux:select label="Tipo de grabación" wire:model.live="recordingType">
                <option value="">Todos los tipos</option>

                @foreach ($recordingTypes as $type => $label)
                    <option value="{{ $type }}">
                        {{ $label }}
                    </option>
                @endforeach

            </flux:select>

            <flux:select label="Período" wire:model.live="period">
                <option value="today">Hoy</option>
                <option value="yesterday">Ayer</option>
                <option value="week">Últimos 7 días</option>
                <option value="month">Últimos 30 días</option>
                <option value="custom">Personalizado</option>
                <option value="all">Todas las fechas</option>
            </flux:select>

        </div>

        @if ($period === 'custom')
            <div class="grid grid-cols-2 gap-3">

                <flux:input type="date" label="Desde" wire:model.live="dateFrom" />

                <flux:input type="date" label="Hasta" wire:model.live="dateTo" />

            </div>
        @endif

        <flux:input icon="magnifying-glass" placeholder="Buscar por cámara o ubicación..."
            wire:model.live.debounce.400ms="search" />

    </section>

    {{-- Encabezado de resultados --}}
    <div class="flex items-center justify-between">

        <div>
            <flux:heading size="lg">
                Grabaciones disponibles
            </flux:heading>

            <flux:text class="mt-1">
                {{ $recordings->total() }} grabaciones encontradas
            </flux:text>
        </div>

        <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" aria-label="Actualizar grabaciones" />

    </div>

    {{-- Listado --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">

        @forelse ($recordings as $recording)
            @php
                $thumbnail = $thumbnailUrls[$recording->id] ?? null;

                $typeLabel = $recordingTypes[$recording->type] ?? 'Grabación';

                $startedAt = $recording->started_at?->copy()->setTimezone($timezone);

                $isEvent = $recording->type === 'event';
            @endphp

            <article wire:key="recording-{{ $recording->id }}"
                class="overflow-hidden rounded-xl border
                       border-slate-200 bg-white
                       dark:border-zinc-700 dark:bg-zinc-900">

                {{-- Miniatura --}}
                <button type="button" wire:click="openRecording({{ $recording->id }})"
                    class="group relative block aspect-video w-full
                           overflow-hidden bg-zinc-950"
                    aria-label="Reproducir grabación">

                    @if ($thumbnail)
                        <img src="{{ $thumbnail }}" alt="Vista previa de la grabación" loading="lazy"
                            class="absolute inset-0 size-full object-cover">
                    @else
                        <div
                            class="absolute inset-0 flex items-center
                                    justify-center text-zinc-700">

                            <flux:icon.video-camera class="size-16" />

                        </div>
                    @endif

                    {{-- Tipo --}}
                    <div class="absolute left-3 top-3">

                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium text-white',
                        
                            'bg-blue-600' => $isEvent,
                        
                            'bg-zinc-800/90' => !$isEvent,
                        ])>

                            @if ($isEvent)
                                <flux:icon.bell class="size-3.5" />
                            @else
                                <flux:icon.film class="size-3.5" />
                            @endif

                            {{ $typeLabel }}

                        </span>

                    </div>

                    {{-- Botón reproducir --}}
                    <div class="absolute inset-0 flex items-center
                                justify-center">

                        <div
                            class="flex size-16 items-center
                                    justify-center rounded-full
                                    border border-white/20 bg-white/15
                                    text-white backdrop-blur-sm
                                    transition group-hover:scale-110
                                    group-hover:bg-teal-600">

                            <flux:icon.play class="ml-1 size-8" />

                        </div>

                    </div>

                    {{-- Duración --}}
                    <span
                        class="absolute bottom-3 right-3
                                 rounded-md bg-black/80 px-2 py-1
                                 text-xs font-semibold text-white
                                 tabular-nums">

                        {{ $recording->duration_label ?? '--:--' }}

                    </span>

                    @if ($recording->is_protected)
                        <span
                            class="absolute right-3 top-3
                                     rounded-md bg-amber-500/90
                                     p-2 text-white">

                            <flux:icon.lock-closed class="size-4" />

                        </span>
                    @endif

                </button>

                {{-- Información --}}
                <div class="space-y-3 p-4">

                    <div class="flex items-start justify-between gap-2">

                        <div class="min-w-0">

                            <div class="truncate font-semibold">

                                {{ $recording->camera?->name ?? 'Cámara' }}

                            </div>

                            <div
                                class="mt-1 text-xs text-slate-500
                                        dark:text-zinc-400">

                                {{ $startedAt?->format('d/m/Y') }}
                                ·
                                {{ $startedAt?->format('H:i:s') }}

                            </div>

                        </div>

                        <span
                            class="inline-flex shrink-0 items-center
                                     gap-1.5 text-xs text-emerald-600
                                     dark:text-emerald-400">

                            <span
                                class="size-2 rounded-full
                                         bg-emerald-500"></span>

                            Disponible

                        </span>

                    </div>

                    {{-- Datos técnicos --}}
                    <div
                        class="flex flex-wrap items-center gap-2
                                text-xs text-slate-500 dark:text-zinc-400">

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

                            {{ number_format($recording->size_mb, 2, ',', '.') }} MB

                        </span>

                    </div>

                    <button type="button" wire:click="openRecording({{ $recording->id }})"
                        class="flex min-h-11 w-full items-center
                               justify-center gap-2 rounded-lg
                               bg-teal-600/10 text-sm font-semibold
                               text-teal-700 transition
                               hover:bg-teal-600/20
                               dark:text-teal-400">

                        <flux:icon.play class="size-5" />

                        Reproducir

                    </button>

                </div>

            </article>

        @empty

            <div
                class="col-span-full rounded-xl border
                        border-dashed border-slate-300
                        bg-white px-5 py-16 text-center
                        dark:border-zinc-700 dark:bg-zinc-900">

                <div
                    class="mx-auto mb-4 flex size-20 items-center
                            justify-center rounded-full
                            bg-slate-100 dark:bg-zinc-800">

                    <flux:icon.film class="size-10 text-zinc-400" />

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

    {{-- Paginación --}}
    @if ($recordings->hasPages())
        <div class="pt-2">
            {{ $recordings->links() }}
        </div>
    @endif

    {{-- ========================================== --}}
    {{-- MODAL DE REPRODUCCIÓN --}}
    {{-- ========================================== --}}

    <flux:modal wire:model.self="showRecordingModal" class="w-full max-w-4xl">

        @if ($selectedRecording)

            @php
                $selectedStartedAt = $selectedRecording->started_at?->copy()->setTimezone($timezone);

                $selectedEndedAt = $selectedRecording->ended_at?->copy()->setTimezone($timezone);
            @endphp

            <div wire:key="recording-player-{{ $selectedRecording->id }}" class="space-y-5">

                {{-- Encabezado --}}
                <div class="flex items-center gap-3 pr-6">

                    <div
                        class="flex size-12 shrink-0 items-center
                                justify-center rounded-xl
                                bg-teal-500/10 text-teal-600
                                dark:text-teal-400">

                        <flux:icon.film class="size-7" />

                    </div>

                    <div class="min-w-0">

                        <flux:heading size="lg">

                            {{ $selectedRecording->camera?->name ?? 'Grabación' }}

                        </flux:heading>

                        <flux:text class="mt-1">

                            {{ $selectedStartedAt?->format('d/m/Y H:i:s') }}

                        </flux:text>

                    </div>

                </div>

                {{-- Reproductor --}}
                <div class="overflow-hidden rounded-xl bg-black">

                    @if ($playbackUrl)

                        <div x-data="{ playbackError: false }" class="relative">

                            <video wire:ignore x-on:error="playbackError = true" x-on:playing="playbackError = false"
                                controls playsinline preload="metadata" class="aspect-video w-full bg-black"
                                @if ($selectedThumbnailUrl) poster="{{ $selectedThumbnailUrl }}" @endif
                                src="{{ $playbackUrl }}"></video>

                            <div x-show="playbackError" x-cloak
                                class="space-y-2 border-t
                                       border-zinc-800 p-4
                                       text-center text-sm text-zinc-300">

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
                                               gap-2 rounded-lg bg-white/10
                                               px-4 py-2 text-white">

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

                {{-- Información técnica --}}
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">

                    @foreach ([['Duración', $selectedRecording->duration_label ?? '-'], ['Resolución', $selectedRecording->resolution ?? '-'], ['Tamaño', number_format($selectedRecording->size_mb, 2, ',', '.') . ' MB'], ['FPS', $selectedRecording->fps ?? '-']] as [$label, $value])
                        <div class="rounded-xl bg-slate-100 p-3
                                    dark:bg-zinc-800">

                            <div
                                class="text-xs text-slate-500
                                        dark:text-zinc-400">

                                {{ $label }}

                            </div>

                            <div class="mt-1 text-sm font-semibold">

                                {{ $value }}

                            </div>

                        </div>
                    @endforeach

                </div>

                {{-- Detalles --}}
                <div
                    class="divide-y divide-slate-200 rounded-xl
                            border border-slate-200
                            dark:divide-zinc-700 dark:border-zinc-700">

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
                            class="flex items-center justify-between
                                    gap-3 px-4 py-3 text-sm">

                            <span class="text-slate-500 dark:text-zinc-400">
                                {{ $label }}
                            </span>

                            <span class="text-right font-medium">
                                {{ $value }}
                            </span>

                        </div>
                    @endforeach

                </div>

                {{-- Acciones --}}
                <div class="flex flex-wrap items-center
                            justify-end gap-3">

                    <flux:button variant="outline" wire:click="closeRecording">
                        Cerrar
                    </flux:button>

                    @if ($downloadUrl)
                        <a href="{{ $downloadUrl }}"
                            class="inline-flex min-h-11 items-center
                                   justify-center gap-2 rounded-lg
                                   bg-teal-700 px-4 text-sm
                                   font-semibold text-white
                                   transition hover:bg-teal-800">

                            <flux:icon.arrow-down-tray class="size-5" />

                            Descargar video

                        </a>
                    @endif

                </div>

            </div>

        @endif

    </flux:modal>

</div>
