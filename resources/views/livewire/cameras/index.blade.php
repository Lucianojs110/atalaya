<div class="space-y-5">

    {{-- Modal de configuración --}}
    <livewire:cameras.settings />

    {{-- Mensajes de error --}}
    @if ($monitorError)
        <div
            class="flex items-center gap-3 rounded-lg
                    border border-red-500/30 bg-red-500/10
                    p-3 text-sm text-red-500">

            <flux:icon.exclamation-triangle class="size-5 shrink-0" />

            <span class="flex-1">{{ $monitorError }}</span>

            <button type="button" wire:click="dismissMessages">
                <flux:icon.x-mark class="size-4" />
            </button>

        </div>
    @endif

    {{-- Mensajes de éxito --}}
    @if ($successMessage)
        <div
            class="flex items-center gap-3 rounded-lg
                    border border-green-500/30 bg-green-500/10
                    p-3 text-sm text-green-600 dark:text-green-400">

            <flux:icon.check-circle class="size-5 shrink-0" />

            <span class="flex-1">{{ $successMessage }}</span>

            <button type="button" wire:click="dismissMessages">
                <flux:icon.x-mark class="size-4" />
            </button>

        </div>
    @endif

    {{-- Cabecera --}}
    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <flux:heading size="xl">
                Cámaras en vivo
            </flux:heading>

            <flux:subheading>
                Centro de monitoreo y protección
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

    @if ($currentSite)

        @php

            $siteEnabled = (bool) $currentSite->protection_enabled;

            $sitePaused = $siteEnabled && $currentSite->protection_paused_until?->isFuture();

            $siteArmed = $siteEnabled && !$sitePaused;

        @endphp

        {{-- Estadísticas --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

            @foreach ([
        [
            'label' => 'Cámaras',
            'value' => $statistics['total'],
            'icon' => 'video-camera',
            'color' => 'text-blue-500',
            'background' => 'bg-blue-500/10',
        ],
        [
            'label' => 'En línea',
            'value' => $statistics['online'],
            'icon' => 'signal',
            'color' => 'text-green-500',
            'background' => 'bg-green-500/10',
        ],
        [
            'label' => 'Protegidas',
            'value' => $statistics['protected'],
            'icon' => 'shield-check',
            'color' => 'text-emerald-500',
            'background' => 'bg-emerald-500/10',
        ],
        [
            'label' => 'Sin conexión',
            'value' => $statistics['offline'],
            'icon' => 'signal-slash',
            'color' => 'text-red-500',
            'background' => 'bg-red-500/10',
        ],
    ] as $stat)
                <div
                    class="flex items-center gap-3 rounded-xl border
                            border-zinc-200 bg-white p-3
                            dark:border-zinc-700 dark:bg-zinc-900">

                    <div @class([
                        'flex size-10 shrink-0 items-center justify-center rounded-lg',
                        $stat['background'],
                        $stat['color'],
                    ])>

                        <flux:icon :name="$stat['icon']" class="size-5" />

                    </div>

                    <div class="min-w-0">

                        <div class="text-xl font-semibold tabular-nums">

                            {{ $stat['value'] }}

                        </div>

                        <div class="truncate text-xs text-zinc-500">

                            {{ $stat['label'] }}

                        </div>

                    </div>

                </div>
            @endforeach

        </div>

        {{-- Protección general de la instalación --}}
        <div
            class="flex flex-wrap items-center justify-between gap-4
                    rounded-xl border border-zinc-200 bg-white p-4
                    dark:border-zinc-700 dark:bg-zinc-900">

            <div class="flex min-w-0 items-center gap-3">

                <div @class([
                    'flex size-12 shrink-0 items-center justify-center rounded-xl',
                    'bg-green-500/10 text-green-500' => $siteArmed,
                    'bg-amber-500/10 text-amber-500' => $sitePaused,
                    'bg-zinc-500/10 text-zinc-500' => !$siteEnabled,
                ])>

                    @if ($sitePaused)
                        <flux:icon.clock class="size-6" />
                    @elseif ($siteArmed)
                        <flux:icon.shield-check class="size-6" />
                    @else
                        <flux:icon.shield-exclamation class="size-6" />
                    @endif

                </div>

                <div class="min-w-0">

                    <flux:heading>

                        @if ($sitePaused)
                            Protección general pausada
                        @elseif ($siteArmed)
                            Protección general habilitada
                        @else
                            Protección general deshabilitada
                        @endif

                    </flux:heading>

                    <flux:text class="text-xs">

                        @if ($sitePaused)
                            Pausada hasta las

                            {{ $currentSite->protection_paused_until->copy()->setTimezone($currentSite->timezone ?: config('app.timezone'))->format('d/m H:i') }}
                        @elseif ($siteArmed)
                            {{ $statistics['protected'] }} de
                            {{ $statistics['total'] }} cámaras con protección vigente.
                        @else
                            Las acciones automáticas están suspendidas.
                        @endif

                    </flux:text>

                </div>

            </div>

            @if ($canManageCurrentSite)

                <div class="flex flex-wrap items-center gap-2">

                    @if (!$siteEnabled)

                        <flux:button variant="primary" icon="shield-check" size="sm"
                            wire:click="enableSiteProtection" wire:loading.attr="disabled">
                            Activar protección
                        </flux:button>
                    @elseif ($sitePaused)
                        <flux:button variant="primary" icon="play" size="sm" wire:click="resumeSiteProtection"
                            wire:loading.attr="disabled">
                            Reanudar
                        </flux:button>
                    @else
                        <flux:dropdown>

                            <flux:button icon="clock" icon:trailing="chevron-down" size="sm">
                                Pausar
                            </flux:button>

                            <flux:menu>

                                @foreach ([
        15 => '15 minutos',
        30 => '30 minutos',
        60 => '1 hora',
        120 => '2 horas',
        480 => '8 horas',
        1440 => '24 horas',
    ] as $minutes => $label)
                                    <flux:menu.item wire:click="pauseSiteProtection({{ $minutes }})"
                                        wire:loading.attr="disabled">
                                        {{ $label }}
                                    </flux:menu.item>
                                @endforeach

                            </flux:menu>

                        </flux:dropdown>

                    @endif

                    @if ($siteEnabled)
                        <flux:button variant="danger" size="sm" icon="shield-exclamation"
                            wire:click="disableSiteProtection"
                            wire:confirm="¿Deshabilitar la protección de toda esta instalación?"
                            wire:loading.attr="disabled">
                            Desactivar
                        </flux:button>
                    @endif

                </div>

            @endif

        </div>

    @endif

    {{-- Área de monitoreo --}}
    <div class="grid grid-cols-1 items-start gap-4
                lg:grid-cols-[280px_minmax(0,1fr)]">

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

                    {{ $configurableCameras->count() }}

                </flux:badge>

            </div>

            <div class="max-h-[750px] space-y-4 overflow-y-auto p-3">

                @forelse ($devices as $deviceId => $deviceCameras)

                    <details wire:key="device-{{ $deviceId }}" open>

                        <summary
                            class="flex cursor-pointer items-center
                                        gap-2 rounded-lg p-2
                                        hover:bg-zinc-100
                                        dark:hover:bg-zinc-800">

                            <flux:icon.server class="size-4 shrink-0 text-zinc-400" />

                            <span class="flex-1 truncate text-sm font-medium">

                                {{ $deviceCameras->first()->device->name }}

                            </span>

                            <span class="text-xs text-zinc-500">

                                {{ $deviceCameras->count() }}

                            </span>

                        </summary>

                        <div
                            class="ml-2 mt-1 space-y-1 border-l
                                    border-zinc-200 pl-2
                                    dark:border-zinc-700">

                            @foreach ($deviceCameras as $camera)
                                @php

                                    $selected = in_array($camera->id, $selectedCameras);

                                    $operational = $cameras->has($camera->id);

                                    $canManage = $cameraPermissions[$camera->id] ?? false;

                                    $protection = $cameraProtection[$camera->id] ?? [];

                                    $protected = $protection['protected'] ?? false;

                                    $protectionEnabled = $protection['enabled'] ?? false;

                                    $cameraPaused =
                                        $protectionEnabled &&
                                        !empty($protection['paused_until']) &&
                                        \Illuminate\Support\Carbon::parse($protection['paused_until'])->isFuture();

                                @endphp

                                <div wire:key="available-camera-{{ $camera->id }}" @class([
                                    'flex items-center gap-1 rounded-lg transition',
                                    'bg-blue-500/10' => $selected,
                                    'hover:bg-zinc-100 dark:hover:bg-zinc-800' => !$selected,
                                ])>

                                    {{-- Seleccionar cámara --}}
                                    <button type="button" wire:click="selectCamera({{ $camera->id }})"
                                        wire:loading.attr="disabled" wire:target="selectCamera"
                                        @disabled($selected || !$operational) @class([
                                            'flex min-w-0 flex-1 items-center gap-2 p-2 text-left',
                                            'text-blue-400' => $selected,
                                            'opacity-50' => !$operational,
                                        ])>

                                        <div class="relative shrink-0">

                                            <span wire:loading.remove wire:target="selectCamera({{ $camera->id }})">

                                                <flux:icon.video-camera class="size-4" />

                                            </span>

                                            <span wire:loading wire:target="selectCamera({{ $camera->id }})">

                                                <flux:icon.arrow-path class="size-4 animate-spin text-blue-400" />

                                            </span>

                                            <span @class([
                                                'absolute -bottom-0.5 -right-0.5 size-2 rounded-full ring-2 ring-white dark:ring-zinc-900',
                                                'bg-green-500' => $operational && $camera->status === 'online',
                                                'bg-red-500' =>
                                                    $operational && in_array($camera->status, ['offline', 'error']),
                                                'bg-zinc-400' => !$operational || $camera->status === 'unknown',
                                            ])></span>

                                        </div>

                                        <div class="min-w-0 flex-1">

                                            <div class="truncate text-sm">

                                                {{ $camera->name }}

                                            </div>

                                            <div class="truncate text-[10px] text-zinc-500">

                                                @if (!$camera->is_active)
                                                    Deshabilitada
                                                @elseif (!$operational)
                                                    Dispositivo deshabilitado
                                                @else
                                                    {{ $protection['status_label'] ?? 'Sin protección' }}
                                                @endif

                                            </div>

                                        </div>

                                        @if ($selected)
                                            <flux:icon.check class="size-3 shrink-0 text-blue-400" />
                                        @endif

                                    </button>

                                    {{-- Protección rápida --}}
                                    @if ($canManage)
                                        <button type="button" wire:click="toggleCameraProtection({{ $camera->id }})"
                                            wire:loading.attr="disabled" wire:target="toggleCameraProtection"
                                            wire:confirm="{{ $protectionEnabled ? '¿Deshabilitar la protección de esta cámara?' : '¿Habilitar la protección de esta cámara?' }}"
                                            title="{{ $protection['status_label'] ?? 'Configurar protección' }}"
                                            aria-label="Cambiar protección" @class([
                                                'inline-flex size-11 shrink-0 items-center justify-center rounded-lg transition sm:size-8',
                                                'disabled:cursor-wait disabled:opacity-50',
                                            
                                                'bg-green-500/10 text-green-500 hover:bg-green-500/20' => $protected,
                                            
                                                'bg-amber-500/10 text-amber-500 hover:bg-amber-500/20' =>
                                                    $protectionEnabled && !$protected,
                                            
                                                'bg-zinc-100 text-zinc-500 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700' => !$protectionEnabled,
                                            ])>

                                            @if ($cameraPaused)
                                                <flux:icon.clock class="size-5 sm:size-4" />
                                            @elseif ($protectionEnabled)
                                                <flux:icon.shield-check class="size-5 sm:size-4" />
                                            @else
                                                <flux:icon.shield-exclamation class="size-5 sm:size-4" />
                                            @endif

                                        </button>

                                        {{-- Configuración --}}
                                        <button type="button" wire:click="openCameraSettings({{ $camera->id }})"
                                            wire:loading.attr="disabled" title="Configurar cámara"
                                            aria-label="Configurar cámara"
                                            class="mr-1 rounded-md p-1.5 text-zinc-400
                                                   transition hover:bg-zinc-200 hover:text-zinc-900
                                                   dark:hover:bg-zinc-700 dark:hover:text-white">

                                            <flux:icon.cog-6-tooth class="size-4" />

                                        </button>
                                    @endif

                                </div>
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
        <div x-data
            class="min-w-0 overflow-hidden rounded-xl border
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

                        $protection = $camera ? $cameraProtection[$camera->id] ?? [] : [];

                        $canManage = $camera && ($cameraPermissions[$camera->id] ?? false);

                        $protected = $protection['protected'] ?? false;

                        $protectionEnabled = $protection['enabled'] ?? false;

                        $cameraPaused =
                            $protectionEnabled &&
                            !empty($protection['paused_until']) &&
                            \Illuminate\Support\Carbon::parse($protection['paused_until'])->isFuture();

                    @endphp

                    <div data-camera-player
                        wire:key="monitor-slot-{{ $slot }}-{{ $cameraId ?? 'empty' }}-{{ $quality }}"
                        class="relative min-w-0 overflow-hidden bg-black">

                        @if ($camera)

                            {{-- Nombre y controles --}}
                            <div
                                class="flex items-center justify-between
                                        gap-2 bg-zinc-900 px-2 py-2">

                                <div class="flex min-w-0 items-center gap-1.5">

                                    @if ($protected)
                                        <flux:icon.shield-check class="size-4 shrink-0 text-green-500" />
                                    @elseif ($protectionEnabled)
                                        <flux:icon.shield-exclamation class="size-4 shrink-0 text-amber-500" />
                                    @else
                                        <flux:icon.shield-exclamation class="size-4 shrink-0 text-zinc-500" />
                                    @endif

                                    <span class="truncate text-xs text-zinc-200">

                                        {{ $camera->name }}

                                    </span>

                                </div>

                                <div class="flex shrink-0 items-center gap-2">

                                    {{-- Calidad --}}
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

                                    {{-- Ampliar --}}
                                    <button type="button" title="Ampliar cámara"
                                        x-on:click="$el.closest('[data-camera-player]').querySelector('iframe')?.requestFullscreen()"
                                        class="text-zinc-400 hover:text-white">

                                        <flux:icon.arrows-pointing-out class="size-4" />

                                    </button>

                                    {{-- Quitar cámara --}}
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
                                        allow="autoplay; fullscreen" allowfullscreen></iframe>
                                @else
                                    <div
                                        class="flex h-full items-center justify-center
                                                text-xs text-zinc-500">

                                        Stream no disponible

                                    </div>
                                @endif

                            </div>

                            {{-- Acciones rápidas --}}
                            <div
                                class="flex min-h-9 items-center justify-between
                                        gap-2 border-t border-zinc-800
                                        bg-zinc-900 px-2 py-1.5">

                                {{-- Estado de protección --}}
                                <div class="flex min-w-0 items-center gap-1.5">

                                    <span @class([
                                        'size-1.5 shrink-0 rounded-full',
                                        'bg-green-500' => $protected,
                                        'bg-amber-500' => $protectionEnabled && !$protected,
                                        'bg-zinc-500' => !$protectionEnabled,
                                    ])></span>

                                    <span class="truncate text-[10px] text-zinc-400"
                                        title="{{ $protection['status_label'] ?? 'Sin protección' }}">

                                        {{ $protection['status_label'] ?? 'Sin protección' }}

                                    </span>

                                </div>

                                @if ($canManage)

                                    <div class="flex shrink-0 items-center gap-1">

                                        {{-- Activar/desactivar protección --}}
                                        <button type="button"
                                            wire:click="toggleCameraProtection({{ $camera->id }})"
                                            wire:loading.attr="disabled"
                                            wire:confirm="{{ $protectionEnabled ? '¿Deshabilitar la protección de esta cámara?' : '¿Habilitar la protección de esta cámara?' }}"
                                            title="{{ $protectionEnabled ? 'Desactivar protección' : 'Activar protección' }}"
                                            @class([
                                                'rounded p-1 transition hover:bg-zinc-700',
                                                'text-green-400' => $protected,
                                                'text-amber-400' => $protectionEnabled && !$protected,
                                                'text-zinc-500' => !$protectionEnabled,
                                            ])>

                                            @if ($protectionEnabled)
                                                <flux:icon.shield-check class="size-4" />
                                            @else
                                                <flux:icon.shield-exclamation class="size-4" />
                                            @endif

                                        </button>

                                        {{-- Pausar o reanudar --}}
                                        @if ($protectionEnabled)

                                            @if ($cameraPaused)
                                                <button type="button"
                                                    wire:click="resumeCameraProtection({{ $camera->id }})"
                                                    wire:loading.attr="disabled" title="Reanudar protección"
                                                    class="rounded p-1 text-amber-400
                                                           hover:bg-zinc-700">

                                                    <flux:icon.play class="size-4" />

                                                </button>
                                            @else
                                                <flux:dropdown>

                                                    <button type="button" title="Pausar protección"
                                                        class="rounded p-1 text-zinc-400
                                                               hover:bg-zinc-700 hover:text-white">

                                                        <flux:icon.clock class="size-4" />

                                                    </button>

                                                    <flux:menu>

                                                        @foreach ([
        15 => '15 minutos',
        30 => '30 minutos',
        60 => '1 hora',
        120 => '2 horas',
        480 => '8 horas',
        1440 => '24 horas',
    ] as $minutes => $label)
                                                            <flux:menu.item
                                                                wire:click="pauseCameraProtection({{ $camera->id }}, {{ $minutes }})"
                                                                wire:loading.attr="disabled">
                                                                {{ $label }}
                                                            </flux:menu.item>
                                                        @endforeach

                                                    </flux:menu>

                                                </flux:dropdown>
                                            @endif

                                        @endif

                                        {{-- Configuración --}}
                                        <button type="button" wire:click="openCameraSettings({{ $camera->id }})"
                                            wire:loading.attr="disabled" title="Configurar cámara"
                                            class="rounded p-1 text-zinc-400
                                                   hover:bg-zinc-700 hover:text-white">

                                            <flux:icon.cog-6-tooth class="size-4" />

                                        </button>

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
