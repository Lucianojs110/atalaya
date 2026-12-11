<div class="space-y-5">

    {{-- ========================================== --}}
    {{-- ENCABEZADO --}}
    {{-- ========================================== --}}

    <div class="flex flex-wrap items-center justify-between gap-3">

        <div>

            <h1 class="text-2xl font-semibold tracking-tight">

                Mis cámaras

            </h1>

            <p class="mt-1 text-sm text-slate-500 dark:text-zinc-400">

                Mirá lo que sucede en tu instalación.

            </p>

        </div>

        @if (count($playingCameras) > 0)
            <flux:button variant="ghost" icon="stop" wire:click="stopAll">

                Cerrar videos

            </flux:button>
        @endif

    </div>

    {{-- ========================================== --}}
    {{-- SELECTOR DE INSTALACIÓN --}}
    {{-- ========================================== --}}

    @if ($sites->isNotEmpty())

        <div
            class="flex items-center gap-3 rounded-xl
                    border border-slate-200 bg-white p-4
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

            <div class="shrink-0 text-right">

                <div class="text-lg font-semibold">

                    {{ $cameras->count() }}

                </div>

                <div class="text-xs text-slate-500">

                    Cámaras

                </div>

            </div>

        </div>

    @endif

    {{-- ========================================== --}}
    {{-- MENSAJES --}}
    {{-- ========================================== --}}

    @if ($errorMessage || $successMessage)

        <div @class([
            'flex items-center gap-3 rounded-xl border p-4 text-sm',
        
            'border-red-500/20 bg-red-500/10 text-red-600 dark:text-red-400' => $errorMessage,
        
            'border-green-500/20 bg-green-500/10 text-green-600 dark:text-green-400' => $successMessage,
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

    {{-- ========================================== --}}
    {{-- LISTADO DE CÁMARAS --}}
    {{-- ========================================== --}}

    <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">

        @forelse ($cameras as $camera)

            @php

                $privacy = !$camera->is_active;

                $privacyError = $privacy && filled($camera->last_error);

                $playing = !$privacy && in_array($camera->id, $playingCameras, true);

                $playing = in_array($camera->id, $playingCameras, true);

                $stream = $cameraStreams[$camera->id] ?? null;

                $protection = $cameraProtection[$camera->id] ?? [];

                $protected = $protection['protected'] ?? false;

                $protectionEnabled = $protection['enabled'] ?? false;

                $canManage = $cameraPermissions[$camera->id] ?? false;

                $paused = $protectionEnabled && $camera->protectionSetting?->paused_until?->isFuture();

                $streamUrl = $stream?->mediamtx_path
                    ? rtrim(config('mediamtx.webrtc_url'), '/') .
                        '/' .
                        rawurlencode($stream->mediamtx_path) .
                        (app()->environment('production') ? '' : '/')
                    : null;
            @endphp

            <article wire:key="customer-camera-card-{{ $camera->id }}" x-data="{
                cameraId: {{ $camera->id }},
            
                fullscreen() {
            
                    const player = this.$refs.player;
            
                    if (!player) return;
            
                    if (document.fullscreenElement) {
            
                        document.exitFullscreen();
            
                    } else if (player.requestFullscreen) {
            
                        player.requestFullscreen().catch(() => {});
            
                    } else if (player.webkitRequestFullscreen) {
            
                        player.webkitRequestFullscreen();
            
                    }
            
                },
            
                reloadPlayer() {
            
                    const iframe = this.$refs.iframe;
            
                    if (iframe) {
            
                        iframe.src = iframe.src;
            
                    }
            
                }
            }"
                x-on:customer-camera-reconnect.window="
                    if (Number($event.detail.cameraId) === cameraId) {
                        $nextTick(() => reloadPlayer());
                    }
                "
                class="overflow-hidden rounded-2xl border
                       border-slate-200 bg-white
                       dark:border-zinc-800 dark:bg-zinc-900">

                {{-- ========================================== --}}
                {{-- CABECERA DE CÁMARA --}}
                {{-- ========================================== --}}

                <div class="flex items-center justify-between gap-3 p-4">

                    <div class="min-w-0 flex-1">

                        <h2 class="truncate text-base font-semibold">

                            {{ $camera->name }}

                        </h2>

                        <div class="mt-1 flex items-center gap-2">

                            <span @class([
                                'size-2 shrink-0 rounded-full',
                            
                                'bg-emerald-500' => $camera->isOnline(),
                            
                                'bg-red-500' => in_array($camera->status, ['offline', 'error']),
                            
                                'bg-zinc-400' => $camera->status === 'unknown',
                            ])></span>

                            <span
                                class="truncate text-xs
                                         text-slate-500 dark:text-zinc-400">

                                {{ $privacy ? ($privacyError ? 'Privacidad no confirmada' : 'Cámara desactivada') : $camera->status_label }}

                                @if ($camera->location)
                                    · {{ $camera->location }}
                                @endif

                            </span>

                        </div>

                    </div>

                    {{-- Configuración de protección --}}


                    {{-- Modo privacidad --}}

                    @if ($canManage)
                        <button type="button" wire:click="toggleCameraPrivacy({{ $camera->id }})"
                            wire:loading.attr="disabled" wire:target="toggleCameraPrivacy({{ $camera->id }})"
                            wire:confirm="{{ $privacy ? '¿Volver a activar esta cámara?' : '¿Desactivar la cámara y activar el modo privacidad?' }}"
                            title="{{ $privacy ? 'Activar cámara' : 'Activar modo privacidad' }}"
                            aria-label="{{ $privacy ? 'Activar cámara' : 'Activar modo privacidad' }}"
                            @class([
                                'flex size-12 shrink-0 items-center justify-center rounded-xl transition disabled:opacity-50',
                            
                                'bg-red-500/10 text-red-500 hover:bg-red-500/20' => $privacy,
                            
                                'bg-slate-100 text-slate-500 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-700' => !$privacy,
                            ])>

                            <span wire:loading.remove wire:target="toggleCameraPrivacy({{ $camera->id }})">

                                @if ($privacy)
                                    <flux:icon.video-camera-slash class="size-6" />
                                @else
                                    <flux:icon.video-camera class="size-6" />
                                @endif

                            </span>

                            <span wire:loading wire:target="toggleCameraPrivacy({{ $camera->id }})">

                                <flux:icon.arrow-path class="size-6 animate-spin" />

                            </span>

                        </button>
                    @endif
                    <button type="button" wire:click="openProtectionModal({{ $camera->id }})"
                        wire:loading.attr="disabled" wire:target="openProtectionModal({{ $camera->id }})"
                        @disabled(!$canManage)
                        title="{{ $canManage ? 'Configurar horarios de protección' : $protection['status_label'] ?? 'Sin protección' }}"
                        aria-label="Configurar protección" @class([
                            'relative flex size-12 shrink-0 items-center justify-center rounded-xl transition',
                        
                            'bg-emerald-500/10 text-emerald-500' => $protected,
                        
                            'bg-amber-500/10 text-amber-500' => $protectionEnabled && !$protected,
                        
                            'bg-slate-100 text-slate-400 dark:bg-zinc-800' => !$protectionEnabled,
                        
                            'cursor-pointer hover:ring-2 hover:ring-teal-500/40' => $canManage,
                        
                            'cursor-default' => !$canManage,
                        ])>

                        <span wire:loading.remove wire:target="openProtectionModal({{ $camera->id }})">

                            @if ($paused)
                                <flux:icon.clock class="size-7" />
                            @elseif ($protected)
                                <flux:icon.shield-check class="size-7" />
                            @else
                                <flux:icon.shield-exclamation class="size-7" />
                            @endif

                        </span>

                        <span wire:loading wire:target="openProtectionModal({{ $camera->id }})">

                            <flux:icon.arrow-path class="size-6 animate-spin" />

                        </span>

                        @if ($canManage)
                            <span
                                class="absolute -bottom-1 -right-1 flex size-5
                     items-center justify-center rounded-full
                     border border-slate-200 bg-white
                     text-slate-500 dark:border-zinc-700
                     dark:bg-zinc-900 dark:text-zinc-300">

                                <flux:icon.cog-6-tooth class="size-3.5" />

                            </span>
                        @endif

                    </button>

                </div>

                {{-- ========================================== --}}
                {{-- REPRODUCTOR --}}
                {{-- ========================================== --}}

                <div x-ref="player"
                    class="relative aspect-video w-full
                           overflow-hidden bg-zinc-950">

                    @if ($privacy)
                        <div
                            class="absolute inset-0 flex flex-col
                items-center justify-center gap-3 p-4
                text-center">

                            <div
                                class="flex size-16 items-center
                    justify-center rounded-full
                    bg-white/5 text-zinc-400">

                                <flux:icon.video-camera-slash class="size-9" />

                            </div>

                            <div class="text-base font-semibold text-white">

                                {{ $privacyError ? 'Privacidad no confirmada' : 'Modo privacidad' }}

                            </div>

                            <p class="max-w-xs text-xs text-zinc-400">

                                {{ $privacyError
                                    ? 'No se pudo confirmar la detención de todas las transmisiones.'
                                    : 'La cámara está desactivada en Atalaya.' }}

                            </p>

                            @if ($canManage)
                                @if ($privacyError)
                                    <button type="button" wire:click="deactivateCamera({{ $camera->id }})"
                                        wire:loading.attr="disabled"
                                        class="rounded-lg bg-amber-500/10
                           px-4 py-2 text-xs font-semibold
                           text-amber-400 hover:bg-amber-500/20">

                                        Reintentar desactivación

                                    </button>
                                @else
                                    <button type="button" wire:click="activateCamera({{ $camera->id }})"
                                        wire:loading.attr="disabled" wire:target="activateCamera({{ $camera->id }})"
                                        class="flex items-center gap-2 rounded-lg
                           bg-white/10 px-4 py-2.5
                           text-sm font-medium text-white
                           transition hover:bg-white/20
                           disabled:opacity-50">

                                        <flux:icon.video-camera class="size-5" />

                                        Activar cámara

                                    </button>
                                @endif
                            @endif

                        </div>
                    @elseif ($playing && $streamUrl)
                        <div wire:key="customer-player-{{ $camera->id }}-{{ $stream->id }}"
                            class="absolute inset-0">

                            <iframe wire:ignore x-ref="iframe" src="{{ $streamUrl }}"
                                title="Video de {{ $camera->name }}"
                                class="absolute inset-0 block h-full w-full border-0" allow="autoplay; fullscreen"
                                allowfullscreen></iframe>

                        </div>
                    @else
                        <div
                            class="absolute inset-0 flex flex-col
                                    items-center justify-center gap-3">

                            <button type="button" wire:click="playCamera({{ $camera->id }})"
                                wire:loading.attr="disabled" wire:target="playCamera({{ $camera->id }})"
                                @disabled(!$streamUrl) aria-label="Ver cámara en vivo"
                                class="flex size-20 items-center justify-center
                                       rounded-full bg-white/10 text-white
                                       transition hover:bg-white/20
                                       disabled:cursor-not-allowed
                                       disabled:opacity-50">

                                <span wire:loading.remove wire:target="playCamera({{ $camera->id }})">

                                    <flux:icon.play class="size-9" />

                                </span>

                                <span wire:loading wire:target="playCamera({{ $camera->id }})">

                                    <flux:icon.arrow-path class="size-9 animate-spin" />

                                </span>

                            </button>

                            <span wire:loading.remove wire:target="playCamera({{ $camera->id }})"
                                class="text-sm font-medium text-zinc-300">

                                {{ $streamUrl ? 'Ver en vivo' : 'Video no disponible' }}

                            </span>

                            <span wire:loading wire:target="playCamera({{ $camera->id }})"
                                class="text-sm text-zinc-400">

                                Conectando cámara...

                            </span>

                        </div>
                    @endif

                </div>

                {{-- ========================================== --}}
                {{-- CONTROLES DE VIDEO --}}
                {{-- ========================================== --}}

                @if ($playing)
                    <div
                        class="flex items-center justify-between gap-2
                                border-t border-zinc-800
                                bg-zinc-900 px-3 py-2 text-white">

                        {{-- Calidad --}}

                        <button type="button" wire:click="toggleQuality({{ $camera->id }})"
                            wire:loading.attr="disabled" wire:target="toggleQuality({{ $camera->id }})"
                            class="flex min-h-11 min-w-12 items-center
                                   justify-center rounded-lg
                                   bg-zinc-800 px-3 text-sm
                                   font-semibold text-blue-400
                                   hover:bg-zinc-700">

                            <span wire:loading.remove wire:target="toggleQuality({{ $camera->id }})">

                                {{ $stream?->type === 'main' ? 'HD' : 'SD' }}

                            </span>

                            <span wire:loading wire:target="toggleQuality({{ $camera->id }})">

                                <flux:icon.arrow-path class="size-5 animate-spin" />

                            </span>

                        </button>

                        <div class="flex items-center gap-2">

                            {{-- Reconectar --}}

                            <button type="button" wire:click="reconnectCamera({{ $camera->id }})"
                                wire:loading.attr="disabled" wire:target="reconnectCamera({{ $camera->id }})"
                                title="Reconectar" aria-label="Reconectar cámara"
                                class="flex size-11 items-center
                                       justify-center rounded-lg
                                       bg-zinc-800 hover:bg-zinc-700">

                                <flux:icon.arrow-path class="size-5" wire:loading.class="animate-spin"
                                    wire:target="reconnectCamera({{ $camera->id }})" />

                            </button>

                            {{-- Pantalla completa --}}

                            <button type="button" x-on:click="fullscreen()" title="Pantalla completa"
                                aria-label="Pantalla completa"
                                class="flex size-11 items-center
                                       justify-center rounded-lg
                                       bg-zinc-800 hover:bg-zinc-700">

                                <flux:icon.arrows-pointing-out class="size-5" />

                            </button>

                            {{-- Cerrar video --}}

                            <button type="button" wire:click="stopCamera({{ $camera->id }})" title="Cerrar video"
                                aria-label="Cerrar video"
                                class="flex size-11 items-center
                                       justify-center rounded-lg
                                       bg-zinc-800 text-red-400
                                       hover:bg-red-500/20">

                                <flux:icon.x-mark class="size-6" />

                            </button>

                        </div>

                    </div>
                @endif

                {{-- ========================================== --}}
                {{-- ESTADO DE PROTECCIÓN --}}
                {{-- ========================================== --}}

                <div
                    class="flex items-center gap-2 border-b
                            border-slate-100 px-4 py-3
                            dark:border-zinc-800">

                    <span @class([
                        'size-2 shrink-0 rounded-full',
                    
                        'bg-emerald-500' => $protected,
                    
                        'bg-amber-500' => $protectionEnabled && !$protected,
                    
                        'bg-zinc-400' => !$protectionEnabled,
                    ])></span>

                    <span class="flex-1 text-sm
                                 text-slate-600 dark:text-zinc-400">

                        {{ $privacy ? 'Protección suspendida por privacidad' : $protection['status_label'] ?? 'Sin protección' }}

                    </span>

                    @if ($paused && !$privacy)
                        <span class="text-xs font-medium text-amber-500">

                            Hasta

                            {{ $camera->protectionSetting->paused_until->copy()->setTimezone($currentSite->timezone ?: config('app.timezone', 'UTC'))->format('d/m H:i') }}

                        </span>
                    @endif

                </div>

                {{-- ========================================== --}}
                {{-- ACCIONES RÁPIDAS --}}
                {{-- ========================================== --}}

                @if ($canManage && !$privacy)
                    <div class="grid grid-cols-2 gap-3 p-3">

                        {{-- Activar / desactivar protección --}}

                        <button type="button" wire:click="toggleProtection({{ $camera->id }})"
                            wire:loading.attr="disabled" wire:target="toggleProtection({{ $camera->id }})"
                            wire:confirm="{{ $protectionEnabled ? '¿Desactivar la protección de esta cámara?' : '¿Activar la protección de esta cámara?' }}"
                            @class([
                                'flex min-h-20 flex-col items-center justify-center gap-2 rounded-xl p-3 transition disabled:opacity-50',
                            
                                'bg-emerald-500/10 text-emerald-600 hover:bg-emerald-500/20 dark:text-emerald-400' => $protected,
                            
                                'bg-amber-500/10 text-amber-600 hover:bg-amber-500/20 dark:text-amber-400' =>
                                    $protectionEnabled && !$protected,
                            
                                'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700' => !$protectionEnabled,
                            ])>

                            @if ($protectionEnabled)
                                <flux:icon.shield-check class="size-7" />
                            @else
                                <flux:icon.shield-exclamation class="size-7" />
                            @endif

                            <span class="text-xs font-semibold">

                                {{ $protectionEnabled ? 'Desactivar protección' : 'Activar protección' }}

                            </span>

                        </button>

                        {{-- Pausar / reanudar --}}

                        @if ($paused)
                            <button type="button" wire:click="resumeProtection({{ $camera->id }})"
                                wire:loading.attr="disabled"
                                class="flex min-h-20 flex-col items-center
                                       justify-center gap-2 rounded-xl
                                       bg-amber-500/10 p-3
                                       text-amber-600 transition
                                       hover:bg-amber-500/20
                                       dark:text-amber-400">

                                <flux:icon.play class="size-7" />

                                <span class="text-xs font-semibold">

                                    Reanudar

                                </span>

                            </button>
                        @elseif ($protectionEnabled)
                            <flux:dropdown class="w-full">

                                <button type="button"
                                    class="flex min-h-20 w-full flex-col
                                           items-center justify-center gap-2
                                           rounded-xl bg-slate-100 p-3
                                           text-slate-600 transition
                                           hover:bg-slate-200
                                           dark:bg-zinc-800
                                           dark:text-zinc-300
                                           dark:hover:bg-zinc-700">

                                    <flux:icon.clock class="size-7" />

                                    <span class="text-xs font-semibold">

                                        Pausar protección

                                    </span>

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
                                            wire:click="pauseProtection({{ $camera->id }}, {{ $minutes }})"
                                            wire:loading.attr="disabled">

                                            {{ $label }}

                                        </flux:menu.item>
                                    @endforeach

                                </flux:menu>

                            </flux:dropdown>
                        @else
                            <button type="button" disabled
                                class="flex min-h-20 flex-col items-center
                                       justify-center gap-2 rounded-xl
                                       bg-slate-50 p-3 text-slate-400
                                       opacity-60 dark:bg-zinc-800">

                                <flux:icon.clock class="size-7" />

                                <span class="text-xs font-semibold">

                                    Pausar protección

                                </span>

                            </button>
                        @endif

                    </div>
                @endif

            </article>

        @empty

            {{-- ========================================== --}}
            {{-- SIN CÁMARAS --}}
            {{-- ========================================== --}}

            <div
                class="flex flex-col items-center rounded-2xl
                        border border-slate-200 bg-white
                        px-5 py-16 text-center lg:col-span-2
                        dark:border-zinc-800 dark:bg-zinc-900">

                <div
                    class="flex size-20 items-center
                            justify-center rounded-full
                            bg-slate-100 text-slate-400
                            dark:bg-zinc-800">

                    <flux:icon.video-camera-slash class="size-10" />

                </div>

                <h2 class="mt-5 text-lg font-semibold">

                    No hay cámaras disponibles

                </h2>

                <p class="mt-2 max-w-sm text-sm
                          text-slate-500 dark:text-zinc-400">

                    Las cámaras aparecerán aquí cuando tu instalador
                    las configure y habilite.

                </p>

            </div>

        @endforelse

    </div>

    {{-- Modal de configuración de protección --}}

    @include('livewire.customer.partials.protection-modal')

</div>
