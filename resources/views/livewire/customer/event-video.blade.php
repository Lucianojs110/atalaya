@php
    $video = $relatedRecordings->first();
@endphp

<div class="space-y-3">

    @if ($video)

        {{-- Reproductor de video --}}

        <div wire:key="event-video-{{ $video->uuid }}" wire:ignore class="overflow-hidden rounded-xl bg-black">

            <video controls playsinline preload="metadata" class="aspect-video w-full bg-black"
                @if ($video->thumbnail_path) poster="{{ route('customer.recordings.thumbnail', [
                    'recording' => $video->uuid,
                ]) }}" @endif>

                <source
                    src="{{ route('customer.recordings.video', [
                        'recording' => $video->uuid,
                    ]) }}"
                    type="video/mp4">

                Tu navegador no permite reproducir este video.

            </video>

        </div>

        {{-- Información y descarga --}}

        <div class="flex items-center justify-between gap-3">

            <div class="min-w-0">

                <div
                    class="flex items-center gap-2 text-sm
                            font-medium text-emerald-600
                            dark:text-emerald-400">

                    <flux:icon.check-circle class="size-5 shrink-0" />

                    Video disponible

                </div>

                @if ($video->duration_label)
                    <div class="mt-1 text-xs text-zinc-500">

                        Duración: {{ $video->duration_label }}

                    </div>
                @endif

            </div>

            <a href="{{ route('customer.recordings.download', [
                'recording' => $video->uuid,
            ]) }}"
                class="inline-flex shrink-0 items-center
                       justify-center gap-2 rounded-lg
                       border border-zinc-200 px-3 py-2
                       text-sm font-medium transition
                       hover:bg-zinc-100
                       dark:border-zinc-700
                       dark:hover:bg-zinc-800">

                <flux:icon.arrow-down-tray class="size-4" />

                Descargar

            </a>

        </div>
    @elseif ($recordingPending)
        {{-- Grabación en procesamiento --}}

        <div wire:poll.5s
            class="flex aspect-video flex-col items-center
                   justify-center gap-3 rounded-xl
                   bg-slate-100 dark:bg-zinc-800">

            <flux:icon.arrow-path class="size-9 animate-spin text-teal-500" />

            <div class="text-sm font-semibold">

                Preparando grabación

            </div>

            <p class="max-w-xs px-4 text-center text-xs
                      text-zinc-500 dark:text-zinc-400">

                Estamos recuperando el video del evento.
                Aparecerá automáticamente cuando esté disponible.

            </p>

        </div>
    @elseif ($recordingFailed)
        {{-- Error de grabación --}}

        <div
            class="flex aspect-video flex-col items-center
                    justify-center gap-3 rounded-xl
                    bg-slate-100 dark:bg-zinc-800">

            <flux:icon.exclamation-circle class="size-10 text-amber-500" />

            <div class="text-sm font-medium">

                No se pudo recuperar el video

            </div>

            <p class="px-4 text-center text-xs text-zinc-500">

                La grabación de este evento no está disponible.

            </p>

        </div>
    @elseif ($selectedEvent->snapshot_path)
        {{-- Captura del evento --}}

        <img src="{{ route('customer.events.snapshot', [
            'event' => $selectedEvent->uuid,
        ]) }}"
            alt="Captura del evento" class="aspect-video w-full rounded-xl
                   bg-black object-contain">
    @else
        {{-- Sin contenido multimedia --}}

        <div wire:poll.5s
            class="flex aspect-video flex-col items-center
                   justify-center gap-3 rounded-xl
                   bg-slate-100 text-zinc-400
                   dark:bg-zinc-800">

            <flux:icon.video-camera class="size-10" />

            <span class="text-sm">

                No hay video disponible

            </span>

        </div>

    @endif

</div>
