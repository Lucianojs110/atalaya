<flux:modal wire:model.self="showProtectionModal" class="w-full max-w-md">

    @if ($protectionCameraId)

        <form wire:submit="saveProtectionSchedule" class="space-y-5">

            {{-- ========================================== --}}
            {{-- ENCABEZADO --}}
            {{-- ========================================== --}}

            <div class="flex items-center gap-3 pr-5">

                <div
                    class="flex size-14 shrink-0 items-center
                            justify-center rounded-xl
                            bg-teal-500/10 text-teal-600
                            dark:text-teal-400">

                    <flux:icon.shield-check class="size-8" />

                </div>

                <div class="min-w-0 flex-1">

                    <flux:heading size="lg">

                        Configurar protección

                    </flux:heading>

                    <flux:text class="mt-1">

                        {{ $protectionCameraName }}

                    </flux:text>

                </div>

            </div>

            {{-- ========================================== --}}
            {{-- MENSAJES DE ERROR --}}
            {{-- ========================================== --}}

            @if ($protectionModalError)
                <div
                    class="flex items-center gap-3 rounded-xl
                            border border-red-500/20
                            bg-red-500/10 p-3 text-sm text-red-500">

                    <flux:icon.exclamation-circle class="size-5 shrink-0" />

                    {{ $protectionModalError }}

                </div>
            @endif

            {{-- ========================================== --}}
            {{-- MODALIDAD DE PROTECCIÓN --}}
            {{-- ========================================== --}}

            <div class="space-y-3">

                <div class="text-sm font-semibold">

                    ¿Cuándo querés activar la protección?

                </div>

                {{-- Siempre activa --}}

                <label @class([
                    'flex cursor-pointer items-center gap-3 rounded-xl border p-4 transition',
                
                    'border-teal-500 bg-teal-500/5' => $protectionMode === 'always',
                
                    'border-slate-200 dark:border-zinc-700' => $protectionMode !== 'always',
                ])>

                    <input type="radio" value="always" wire:model.live="protectionMode"
                        class="size-5 shrink-0 accent-teal-600">

                    <div
                        class="flex size-11 shrink-0
                                items-center justify-center
                                rounded-lg bg-teal-500/10
                                text-teal-600 dark:text-teal-400">

                        <flux:icon.shield-check class="size-6" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="text-sm font-semibold">

                            Siempre activa

                        </div>

                        <div class="mt-1 text-xs text-slate-500
                                    dark:text-zinc-400">

                            Todos los días, las 24 horas.

                        </div>

                    </div>

                </label>

                {{-- Protección programada --}}

                <label @class([
                    'flex cursor-pointer items-center gap-3 rounded-xl border p-4 transition',
                
                    'border-teal-500 bg-teal-500/5' => $protectionMode === 'scheduled',
                
                    'border-slate-200 dark:border-zinc-700' => $protectionMode !== 'scheduled',
                ])>

                    <input type="radio" value="scheduled" wire:model.live="protectionMode"
                        class="size-5 shrink-0 accent-teal-600">

                    <div
                        class="flex size-11 shrink-0
                                items-center justify-center
                                rounded-lg bg-blue-500/10
                                text-blue-500">

                        <flux:icon.calendar-days class="size-6" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="text-sm font-semibold">

                            Por días y horarios

                        </div>

                        <div class="mt-1 text-xs text-slate-500
                                    dark:text-zinc-400">

                            Activación automática.

                        </div>

                    </div>

                </label>

                @error('protectionMode')
                    <p class="text-xs text-red-500">

                        {{ $message }}

                    </p>
                @enderror

            </div>

            {{-- ========================================== --}}
            {{-- CONFIGURACIÓN DE HORARIOS --}}
            {{-- ========================================== --}}

            @if ($protectionMode === 'scheduled')

                <div class="space-y-5">

                    {{-- Días de la semana --}}

                    <div class="space-y-3">

                        <div>

                            <div class="text-sm font-semibold">

                                Días de activación

                            </div>

                            <p
                                class="mt-1 text-xs text-slate-500
                                      dark:text-zinc-400">

                                Tocá los días que querés proteger.

                            </p>

                        </div>

                        <div class="grid grid-cols-7 gap-1.5">

                            @foreach ([
        1 => 'Lun',
        2 => 'Mar',
        3 => 'Mié',
        4 => 'Jue',
        5 => 'Vie',
        6 => 'Sáb',
        7 => 'Dom',
    ] as $day => $label)
                                @php

                                    $selected = in_array($day, $protectionDays);

                                @endphp

                                <button type="button" wire:key="protection-day-{{ $day }}"
                                    wire:click="toggleProtectionDay({{ $day }})" wire:loading.attr="disabled"
                                    aria-label="{{ $days[$day] ?? $label }}"
                                    aria-pressed="{{ $selected ? 'true' : 'false' }}" @class([
                                        'flex min-h-12 min-w-0 flex-col items-center justify-center gap-1 rounded-xl border py-2 text-xs font-semibold transition',
                                    
                                        'border-teal-600 bg-teal-600 text-white' => $selected,
                                    
                                        'border-slate-200 bg-slate-50 text-slate-500 hover:border-teal-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400' => !$selected,
                                    ])>

                                    {{ $label }}

                                    @if ($selected)
                                        <flux:icon.check class="size-3.5" />
                                    @else
                                        <span class="size-3.5"></span>
                                    @endif

                                </button>
                            @endforeach

                        </div>

                        {{-- Atajos --}}

                        <div class="flex flex-wrap gap-2">

                            <button type="button" wire:click="selectProtectionDays('all')" wire:loading.attr="disabled"
                                class="min-h-9 rounded-lg border
                                       border-slate-200 px-3 py-2
                                       text-xs font-medium
                                       transition hover:border-teal-500
                                       dark:border-zinc-700">

                                Todos

                            </button>

                            <button type="button" wire:click="selectProtectionDays('weekdays')"
                                wire:loading.attr="disabled"
                                class="min-h-9 rounded-lg border
                                       border-slate-200 px-3 py-2
                                       text-xs font-medium
                                       transition hover:border-teal-500
                                       dark:border-zinc-700">

                                Lunes a viernes

                            </button>

                            <button type="button" wire:click="selectProtectionDays('weekend')"
                                wire:loading.attr="disabled"
                                class="min-h-9 rounded-lg border
                                       border-slate-200 px-3 py-2
                                       text-xs font-medium
                                       transition hover:border-teal-500
                                       dark:border-zinc-700">

                                Fin de semana

                            </button>

                        </div>

                        @error('protectionDays')
                            <p class="text-xs text-red-500">

                                {{ $message }}

                            </p>
                        @enderror

                    </div>

                    {{-- ========================================== --}}
                    {{-- HORAS --}}
                    {{-- ========================================== --}}

                    <div class="space-y-3">

                        <div class="text-sm font-semibold">

                            Horario de protección

                        </div>

                        <div class="grid grid-cols-2 gap-3">

                            <div class="space-y-2">

                                <div
                                    class="flex items-center gap-2
                                            text-xs font-medium
                                            text-emerald-600
                                            dark:text-emerald-400">

                                    <flux:icon.shield-check class="size-4" />

                                    Activar a las

                                </div>

                                <flux:input type="time" wire:model.live="protectionStartTime"
                                    aria-label="Hora de activación" />

                            </div>

                            <div class="space-y-2">

                                <div
                                    class="flex items-center gap-2
                                            text-xs font-medium
                                            text-slate-500
                                            dark:text-zinc-400">

                                    <flux:icon.shield-exclamation class="size-4" />

                                    Desactivar a las

                                </div>

                                <flux:input type="time" wire:model.live="protectionEndTime"
                                    aria-label="Hora de desactivación" />

                            </div>

                        </div>

                        {{-- Horario nocturno --}}

                        @if ($protectionStartTime && $protectionEndTime && $protectionStartTime > $protectionEndTime)
                            <div
                                class="flex items-center gap-3
                                        rounded-xl bg-indigo-500/10
                                        p-3 text-xs text-indigo-600
                                        dark:text-indigo-400">

                                <flux:icon.moon class="size-5 shrink-0" />

                                <span>

                                    La protección continúa hasta
                                    la mañana del día siguiente.

                                </span>

                            </div>
                        @endif

                        @if ($protectionStartTime && $protectionStartTime === $protectionEndTime)
                            <div class="text-xs text-amber-500">

                                Las horas deben ser diferentes.
                                Para proteger las 24 horas,
                                seleccioná «Siempre activa».

                            </div>
                        @endif

                    </div>

                    {{-- ========================================== --}}
                    {{-- HORARIOS AVANZADOS EXISTENTES --}}
                    {{-- ========================================== --}}

                    @if ($hasAdvancedSchedules)
                        <div
                            class="space-y-3 rounded-xl
                                    border border-amber-500/20
                                    bg-amber-500/10 p-4">

                            <div
                                class="flex items-start gap-2
                                        text-amber-600
                                        dark:text-amber-400">

                                <flux:icon.exclamation-triangle class="size-5 shrink-0" />

                                <div>

                                    <div class="text-sm font-semibold">

                                        Horarios personalizados

                                    </div>

                                    <p class="mt-1 text-xs leading-relaxed">

                                        Esta cámara tiene horarios
                                        avanzados configurados.
                                        Si guardás este nuevo horario,
                                        se reemplazarán los anteriores.

                                    </p>

                                </div>

                            </div>

                            <flux:checkbox label="Reemplazar los horarios anteriores"
                                wire:model.live="replaceAdvancedSchedules" />

                            @error('replaceAdvancedSchedules')
                                <p class="text-xs text-red-500">

                                    {{ $message }}

                                </p>
                            @enderror

                        </div>
                    @endif

                    {{-- ========================================== --}}
                    {{-- RESUMEN --}}
                    {{-- ========================================== --}}

                    <div
                        class="space-y-3 rounded-xl
                                border border-slate-200
                                bg-slate-50 p-4
                                dark:border-zinc-700
                                dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.calendar-days
                                class="size-5 text-teal-600
                                       dark:text-teal-400" />

                            <div class="text-sm font-semibold">

                                Tu horario de protección

                            </div>

                        </div>

                        @if (count($protectionDays) > 0)

                            <div class="flex flex-wrap gap-1.5">

                                @foreach ($days as $day => $label)
                                    @if (in_array($day, $protectionDays))
                                        <span
                                            class="rounded-md
                                                     bg-teal-500/10
                                                     px-2 py-1 text-xs
                                                     font-medium
                                                     text-teal-700
                                                     dark:text-teal-400">

                                            {{ $label }}

                                        </span>
                                    @endif
                                @endforeach

                            </div>

                            <div class="flex items-center gap-3">

                                <span
                                    class="text-lg font-semibold
                                             tabular-nums">

                                    {{ $protectionStartTime }}

                                </span>

                                <flux:icon.arrow-right class="size-4 text-slate-400" />

                                <span
                                    class="text-lg font-semibold
                                             tabular-nums">

                                    {{ $protectionEndTime }}

                                </span>

                            </div>

                            @if ($protectionStartTime > $protectionEndTime)
                                <p
                                    class="text-xs text-slate-500
                                          dark:text-zinc-400">

                                    Hasta el día siguiente.

                                </p>
                            @endif
                        @else
                            <p class="text-sm text-amber-500">

                                Seleccioná al menos un día.

                            </p>

                        @endif

                    </div>

                </div>

            @endif

            {{-- ========================================== --}}
            {{-- INFORMACIÓN --}}
            {{-- ========================================== --}}

            <div
                class="flex items-start gap-2
                        text-xs leading-relaxed
                        text-slate-500 dark:text-zinc-400">

                <flux:icon.information-circle class="mt-0.5 size-4 shrink-0" />

                <span>

                    Los horarios se aplican cuando la protección
                    está habilitada. No interrumpen el video en vivo
                    ni las grabaciones de la cámara.

                </span>

            </div>

            {{-- ========================================== --}}
            {{-- BOTONES --}}
            {{-- ========================================== --}}

            <div
                class="grid grid-cols-2 gap-3
                        border-t border-slate-200 pt-4
                        dark:border-zinc-700">

                <button type="button" wire:click="closeProtectionModal" wire:loading.attr="disabled"
                    wire:target="saveProtectionSchedule"
                    class="flex min-h-12 items-center
                           justify-center rounded-xl
                           border border-slate-200 px-4
                           text-sm font-semibold transition
                           hover:bg-slate-100
                           dark:border-zinc-700
                           dark:hover:bg-zinc-800">

                    Cancelar

                </button>

                <button type="submit" wire:loading.attr="disabled" @disabled(
                    $protectionMode === 'scheduled' &&
                        (empty($protectionDays) ||
                            $protectionStartTime === $protectionEndTime ||
                            ($hasAdvancedSchedules && !$replaceAdvancedSchedules)))
                    class="flex min-h-12 items-center
                           justify-center gap-2 rounded-xl
                           bg-teal-700 px-4 text-sm
                           font-semibold text-white
                           transition hover:bg-teal-800
                           disabled:cursor-not-allowed
                           disabled:opacity-50">

                    <span wire:loading.remove wire:target="saveProtectionSchedule" class="flex items-center gap-2">

                        <flux:icon.check class="size-5" />

                        Guardar

                    </span>

                    <span wire:loading wire:target="saveProtectionSchedule">

                        <flux:icon.arrow-path class="size-5 animate-spin" />

                    </span>

                </button>

            </div>

        </form>

    @endif

</flux:modal>
