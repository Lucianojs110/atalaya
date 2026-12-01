<div class="space-y-5">

    @if ($monitorError)
        <div
            class="flex items-center gap-3 rounded-lg
                border border-red-500/30 bg-red-500/10
                p-3 text-sm text-red-500">

            <flux:icon.exclamation-triangle class="size-5 shrink-0" />

            <span>{{ $monitorError }}</span>

        </div>
    @endif

    {{-- Cabecera --}}
    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <flux:heading size="xl">
                Cámaras en vivo
            </flux:heading>

            <flux:subheading>
                Centro de monitoreo
            </flux:subheading>
        </div>

        <flux:button variant="ghost" icon="x-mark" wire:click="clearMonitor">

            Limpiar monitor

        </flux:button>

    </div>

    {{-- Barra de herramientas --}}
    <div
        class="flex flex-wrap items-end justify-between gap-4
                rounded-xl border border-zinc-200 bg-white p-4
                dark:border-zinc-700 dark:bg-zinc-900">

        {{-- Selector de instalación --}}
        <div class="w-full sm:w-72">

            <flux:select label="Instalación" wire:model.live="siteId">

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

        {{-- Distribución --}}
        <div class="space-y-2">

            <flux:text>Distribución</flux:text>

            <div class="flex items-center gap-1">

                @foreach ([1, 4, 9, 16] as $size)
                    <button type="button" wire:click="setGridSize({{ $size }})"
                        title="{{ $size }} cámaras" @class([
                            'flex size-10 items-center justify-center rounded-lg border transition',
                            'border-blue-500 bg-blue-500/15 text-blue-400' => $gridSize === $size,
                            'border-zinc-300 text-zinc-500 hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800' =>
                                $gridSize !== $size,
                        ])>

                        <div class="grid size-5 gap-0.5"
                            style="grid-template-columns: repeat({{ (int) sqrt($size) }}, minmax(0, 1fr));">

                            @for ($i = 0; $i < $size; $i++)
                                <div class="rounded-[1px] border border-current"></div>
                            @endfor

                        </div>

                    </button>
                @endforeach

            </div>

        </div>

    </div>

    {{-- Área de monitoreo --}}
    <div class="grid grid-cols-1 items-start gap-4
                lg:grid-cols-[250px_minmax(0,1fr)]">

        {{-- Panel de dispositivos --}}
        <div
            class="overflow-hidden rounded-xl border
                    border-zinc-200 bg-white
                    dark:border-zinc-700 dark:bg-zinc-900">

            <div
                class="flex items-center justify-between
                        border-b border-zinc-200 p-4
                        dark:border-zinc-700">

                <flux:heading>
                    Dispositivos
                </flux:heading>

                <flux:badge size="sm">
                    {{ $cameras->count() }}
                </flux:badge>

            </div>

            <div class="max-h-[650px] space-y-4 overflow-y-auto p-3">

                @forelse ($devices as $deviceId => $deviceCameras)

                    <details wire:key="device-{{ $deviceId }}" open>

                        <summary
                            class="flex cursor-pointer items-center
                                        gap-2 rounded-lg p-2
                                        hover:bg-zinc-100
                                        dark:hover:bg-zinc-800">

                            <flux:icon.server class="size-4 shrink-0 text-zinc-400" />

                            <span class="truncate text-sm font-medium">
                                {{ $deviceCameras->first()->device->name }}
                            </span>

                        </summary>

                        <div
                            class="ml-3 mt-1 space-y-1 border-l
                                    border-zinc-200 pl-2
                                    dark:border-zinc-700">

                            @foreach ($deviceCameras as $camera)
                                @php
                                    $selected = in_array($camera->id, $selectedCameras);
                                @endphp

                                <button type="button" wire:key="available-camera-{{ $camera->id }}"
                                    wire:click="selectCamera({{ $camera->id }})" wire:loading.attr="disabled"
                                    wire:target="selectCamera" @disabled($selected)
                                    @class([
                                        'flex w-full items-center gap-2 rounded-lg p-2 text-left text-sm transition',
                                        'bg-blue-500/15 text-blue-400' => $selected,
                                        'hover:bg-zinc-100 dark:hover:bg-zinc-800' => !$selected,
                                        'disabled:cursor-wait' => !$selected,
                                    ])>

                                    <span wire:loading.remove wire:target="selectCamera({{ $camera->id }})">

                                        <flux:icon.video-camera class="size-4 shrink-0" />

                                    </span>

                                    <span wire:loading wire:target="selectCamera({{ $camera->id }})">

                                        <flux:icon.arrow-path class="size-4 shrink-0 animate-spin text-blue-400" />

                                    </span>

                                    <span class="flex-1 truncate">
                                        {{ $camera->name }}
                                    </span>

                                    @if ($selected)
                                        <flux:icon.check class="size-4 text-blue-400" />
                                    @else
                                        <flux:icon.plus class="size-4 text-zinc-500" />
                                    @endif

                                </button>
                            @endforeach

                        </div>

                    </details>

                @empty

                    <div class="py-8 text-center">

                        <flux:icon.video-camera class="mx-auto mb-3 size-8 text-zinc-500" />

                        <flux:text>
                            No hay cámaras disponibles.
                        </flux:text>

                    </div>

                @endforelse

            </div>

        </div>

        {{-- Monitor --}}
        <div x-data class="min-w-0 overflow-hidden rounded-xl border
                   border-zinc-700 bg-zinc-950">

            {{-- Cabecera del monitor --}}
            <div class="flex items-center justify-between
                        border-b border-zinc-800 px-4 py-3">

                <div class="flex items-center gap-2">

                    <span class="size-2 rounded-full bg-blue-500"></span>

                    <span class="text-sm text-zinc-300">
                        Monitor en vivo
                    </span>

                    <span class="text-xs text-zinc-500">
                        {{ count($selectedCameras) }}/{{ $gridSize }}
                    </span>

                </div>

                <button type="button" title="Pantalla completa"
                    x-on:click="
                        if (document.fullscreenElement) {
                            document.exitFullscreen();
                        } else {
                            $root.requestFullscreen();
                        }
                    "
                    class="rounded p-1 text-zinc-400
                           hover:bg-zinc-800 hover:text-white">

                    <flux:icon.arrows-pointing-out class="size-5" />

                </button>

            </div>

            {{-- Cuadrícula --}}
            <div @class([
                'grid gap-1 bg-zinc-800 p-1',
                'grid-cols-1' => $gridSize === 1,
                'grid-cols-1 sm:grid-cols-2' => $gridSize === 4,
                'grid-cols-2 xl:grid-cols-3' => $gridSize === 9,
                'grid-cols-2 xl:grid-cols-4' => $gridSize === 16,
            ])>

                @for ($slot = 0; $slot < $gridSize; $slot++)

                    @php

                        $cameraId = $selectedCameras[$slot] ?? null;

                        $camera = $cameraId ? $cameras->get($cameraId) : null;

                        $quality = $camera ? $qualities[$camera->id] ?? 'sub' : 'sub';

                        $stream = $camera
                            ? ($quality === 'main'
                                ? $camera->mainStream
                                : ($camera->subStream?->is_active
                                    ? $camera->subStream
                                    : $camera->mainStream))
                            : null;
                    @endphp

                    <div data-camera-player
                        wire:key="monitor-slot-{{ $slot }}-{{ $cameraId ?? 'empty' }}-{{ $quality }}"
                        class="relative min-w-0 overflow-hidden bg-black">

                        @if ($camera)
                            {{-- Nombre y controles --}}
                            <div
                                class="flex items-center justify-between
                                        gap-2 bg-zinc-900 px-2 py-2">

                                <span class="truncate text-xs text-zinc-200">
                                    {{ $camera->name }}
                                </span>

                                <div class="flex shrink-0 items-center gap-2">

                                    <button type="button" wire:click="toggleQuality({{ $camera->id }})"
                                        wire:loading.attr="disabled" wire:target="toggleQuality"
                                        class="flex items-center justify-center gap-1 rounded
           bg-zinc-800 px-2 py-1 text-[10px] font-semibold
           text-blue-400 hover:bg-zinc-700
           disabled:cursor-wait disabled:opacity-50">

                                        <span wire:loading.remove wire:target="toggleQuality({{ $camera->id }})">

                                            {{ $stream?->type === 'main' ? 'HD' : 'SD' }}

                                        </span>

                                        <span wire:loading wire:target="toggleQuality({{ $camera->id }})">

                                            <flux:icon.arrow-path class="size-3 animate-spin" />

                                        </span>

                                    </button>

                                    <button type="button" title="Ampliar cámara"
                                        x-on:click="$el.closest('[data-camera-player]').querySelector('iframe')?.requestFullscreen()"
                                        class="text-zinc-400 hover:text-white">

                                        <flux:icon.arrows-pointing-out class="size-4" />

                                    </button>

                                    <button type="button" title="Quitar cámara"
                                        wire:click="removeCamera({{ $slot }})"
                                        class="text-zinc-400 hover:text-red-400">

                                        <flux:icon.x-mark class="size-4" />

                                    </button>

                                </div>

                            </div>

                            {{-- Video --}}
                            <div class="relative aspect-video w-full min-w-0 overflow-hidden bg-black"
                                wire:key="player-{{ $slot }}-{{ $stream?->id ?? 'empty' }}">

                                @if ($stream?->is_active && $stream?->mediamtx_path)
                                    <iframe wire:ignore
                                        src="{{ rtrim(config('mediamtx.webrtc_url'), '/') }}/{{ rawurlencode($stream->mediamtx_path) }}{{ app()->environment('production') ? '' : '/' }}"
                                        class="absolute inset-0 block h-full w-full border-0"
                                        allow="autoplay; fullscreen" allowfullscreen>
                                    </iframe>
                                @else
                                    <div class="flex h-full items-center justify-center text-xs text-zinc-500">
                                        Stream no disponible
                                    </div>
                                @endif

                            </div>
                        @else
                            {{-- Espacio vacío --}}
                            <div
                                class="flex aspect-video flex-col
                                        items-center justify-center
                                        gap-2 bg-zinc-950">

                                <flux:icon.plus class="size-7 text-zinc-700" />

                                <span class="text-xs text-zinc-600">
                                    Seleccionar cámara
                                </span>

                            </div>
                        @endif

                    </div>

                @endfor

            </div>

        </div>

    </div>

</div>
