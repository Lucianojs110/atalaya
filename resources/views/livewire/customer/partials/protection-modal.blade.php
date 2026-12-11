<flux:modal wire:model.self="showProtectionModal" class="w-full max-w-lg">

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
            {{-- ERRORES --}}
            {{-- ========================================== --}}

            @if ($protectionModalError || $errors->any())

                <div
                    class="space-y-2 rounded-xl border
                            border-red-500/20 bg-red-500/10
                            p-3 text-sm text-red-500">

                    @if ($protectionModalError)
                        <p>{{ $protectionModalError }}</p>
                    @endif

                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach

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

            </div>

            {{-- ========================================== --}}
            {{-- CONFIGURACIÓN PROGRAMADA --}}
            {{-- ========================================== --}}

            @if ($protectionMode === 'scheduled')

                <div class="space-y-5">

                    {{-- ====================================== --}}
                    {{-- DÍAS DE ACTIVACIÓN --}}
                    {{-- ====================================== --}}

                    <div class="space-y-3">

                        <div class="text-sm font-semibold">
                            Días de activación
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

                                    $special = isset($specialSchedules[$day]);

                                @endphp

                                <button type="button" wire:key="protection-day-{{ $day }}"
                                    wire:loading.attr="disabled" x-data="{
                                        timer: null,
                                        longPressed: false,
                                        pointerId: null,
                                        startX: 0,
                                        startY: 0,
                                    
                                        startPress(event) {
                                    
                                            if (
                                                !event.isPrimary ||
                                                event.button !== 0
                                            ) {
                                                return;
                                            }
                                    
                                            this.cancelPress();
                                    
                                            this.longPressed = false;
                                    
                                            this.pointerId =
                                                event.pointerId;
                                    
                                            this.startX =
                                                event.clientX;
                                    
                                            this.startY =
                                                event.clientY;
                                    
                                            this.timer = setTimeout(() => {
                                    
                                                this.timer = null;
                                    
                                                this.longPressed = true;
                                    
                                                $wire.openSpecialSchedule(
                                                    {{ $day }}
                                                );
                                    
                                            }, 500);
                                        },
                                    
                                        movePress(event) {
                                    
                                            if (
                                                event.pointerId !==
                                                this.pointerId
                                            ) {
                                                return;
                                            }
                                    
                                            const distance = Math.hypot(
                                                event.clientX - this.startX,
                                                event.clientY - this.startY
                                            );
                                    
                                            if (distance > 10) {
                                    
                                                this.longPressed = true;
                                    
                                                this.cancelPress();
                                            }
                                        },
                                    
                                        cancelPress() {
                                    
                                            if (this.timer !== null) {
                                    
                                                clearTimeout(this.timer);
                                    
                                                this.timer = null;
                                            }
                                    
                                            this.pointerId = null;
                                        },
                                    
                                        handleClick(event) {
                                    
                                            if (
                                                this.longPressed &&
                                                event.detail !== 0
                                            ) {
                                    
                                                this.longPressed = false;
                                    
                                                return;
                                            }
                                    
                                            this.longPressed = false;
                                    
                                            $wire.toggleProtectionDay(
                                                {{ $day }}
                                            );
                                        },
                                    
                                        destroy() {
                                    
                                            this.cancelPress();
                                        }
                                    }"
                                    x-on:pointerdown="startPress($event)" x-on:pointermove="movePress($event)"
                                    x-on:pointerup.window="cancelPress()" x-on:pointerleave="cancelPress()"
                                    x-on:pointercancel="cancelPress()" x-on:contextmenu.prevent
                                    x-on:click.prevent.stop="handleClick($event)"
                                    x-on:keydown.shift.enter.prevent="
                                        cancelPress();
                                        $wire.openSpecialSchedule({{ $day }});
                                    "
                                    aria-label="{{ $days[$day] ?? $label }}{{ $special ? ', horario especial' : '' }}"
                                    aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                    title="Tocá para seleccionar. Mantené presionado para personalizar."
                                    @class([
                                        'relative flex min-h-14 min-w-0 select-none touch-manipulation flex-col items-center justify-center gap-1.5 rounded-xl border py-2 text-xs font-semibold transition active:scale-95',
                                    
                                        'border-blue-600 bg-blue-600 text-white' => $selected && $special,
                                    
                                        'border-teal-600 bg-teal-600 text-white' => $selected && !$special,
                                    
                                        'border-slate-200 bg-slate-50 text-slate-400 hover:border-teal-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400' => !$selected,
                                    ])>

                                    {{ $label }}

                                    @if ($selected && $special)
                                        <flux:icon.clock class="size-4" />
                                    @elseif ($selected)
                                        <flux:icon.check class="size-4" />
                                    @else
                                        <span class="size-4"></span>
                                    @endif

                                </button>
                            @endforeach

                        </div>

                        {{-- Instrucciones --}}

                        <div
                            class="flex items-start gap-2
                                    rounded-lg bg-blue-500/5
                                    p-3 text-xs leading-relaxed
                                    text-slate-500
                                    dark:text-zinc-400">

                            <flux:icon.information-circle
                                class="mt-0.5 size-4 shrink-0
                                       text-blue-500" />

                            <span>

                                Tocá un día para seleccionarlo.
                                Mantenelo presionado para configurar
                                un horario especial.

                            </span>

                        </div>

                        {{-- Referencias --}}

                        <div
                            class="flex flex-wrap items-center
                                    gap-x-4 gap-y-2 text-xs
                                    text-slate-500
                                    dark:text-zinc-400">

                            <div class="flex items-center gap-1.5">

                                <span
                                    class="size-2.5 rounded-full
                                             bg-teal-600"></span>

                                Horario general

                            </div>

                            <div class="flex items-center gap-1.5">

                                <span
                                    class="size-2.5 rounded-full
                                             bg-blue-600"></span>

                                Especial

                            </div>

                            <div class="flex items-center gap-1.5">

                                <span
                                    class="size-2.5 rounded-full
                                             bg-slate-300
                                             dark:bg-zinc-600"></span>

                                Desactivado

                            </div>

                        </div>

                        {{-- Atajos --}}

                        <div class="flex flex-wrap gap-2">

                            @foreach ([
        'all' => 'Todos',
        'weekdays' => 'Lunes a viernes',
        'weekend' => 'Fin de semana',
        'none' => 'Ninguno',
    ] as $preset => $label)
                                <button type="button" wire:click="selectProtectionDays('{{ $preset }}')"
                                    wire:loading.attr="disabled"
                                    class="min-h-9 rounded-lg border
                                           border-slate-200 px-3 py-2
                                           text-xs font-medium
                                           transition
                                           hover:border-teal-500
                                           dark:border-zinc-700">

                                    {{ $label }}

                                </button>
                            @endforeach

                        </div>

                        @error('protectionDays')
                            <p class="text-xs text-red-500">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- ====================================== --}}
                    {{-- EDITOR DE HORARIO ESPECIAL --}}
                    {{-- ====================================== --}}

                    @if ($editingProtectionDay !== null)

                        <section wire:key="special-editor-{{ $editingProtectionDay }}"
                            class="space-y-4 rounded-xl border
                                   border-blue-500/30
                                   bg-blue-500/5 p-4">

                            {{-- Encabezado --}}

                            <div class="flex items-center gap-3">

                                <div
                                    class="flex size-11 shrink-0
                                            items-center justify-center
                                            rounded-xl bg-blue-500/10
                                            text-blue-500">

                                    <flux:icon.clock class="size-6" />

                                </div>

                                <div class="min-w-0 flex-1">

                                    <div class="text-sm font-semibold">

                                        Horario especial

                                    </div>

                                    <div class="text-xs text-blue-500">

                                        {{ $days[$editingProtectionDay] ?? '' }}

                                    </div>

                                </div>

                                <button type="button" wire:click="closeSpecialSchedule"
                                    class="flex size-9 items-center
                                           justify-center rounded-lg
                                           text-slate-400
                                           hover:bg-slate-200
                                           dark:hover:bg-zinc-700"
                                    aria-label="Cerrar horario especial">

                                    <flux:icon.x-mark class="size-5" />

                                </button>

                            </div>

                            {{-- Todo el día --}}

                            <div
                                class="rounded-xl border
                                        border-blue-500/15
                                        bg-white p-3
                                        dark:bg-zinc-900">

                                <flux:switch label="Todo el día" description="Protección durante las 24 horas."
                                    wire:model.live="specialAllDay" />

                            </div>

                            {{-- Horario especial --}}

                            @if (!$specialAllDay)

                                <div class="grid grid-cols-2 gap-3">

                                    <div class="min-w-0 space-y-2">

                                        <div
                                            class="text-xs font-medium
                                                    text-emerald-600
                                                    dark:text-emerald-400">

                                            Activar a las

                                        </div>

                                        <flux:input type="time" wire:model.live="specialStartTime"
                                            aria-label="Hora especial de activación" />

                                        @error('specialStartTime')
                                            <p class="text-xs text-red-500">
                                                {{ $message }}
                                            </p>
                                        @enderror

                                    </div>

                                    <div class="min-w-0 space-y-2">

                                        <div
                                            class="text-xs font-medium
                                                    text-slate-500
                                                    dark:text-zinc-400">

                                            Desactivar a las

                                        </div>

                                        <flux:input type="time" wire:model.live="specialEndTime"
                                            aria-label="Hora especial de desactivación" />

                                        @error('specialEndTime')
                                            <p class="text-xs text-red-500">
                                                {{ $message }}
                                            </p>
                                        @enderror

                                    </div>

                                </div>

                                @if ($specialStartTime && $specialEndTime && $specialStartTime > $specialEndTime)
                                    <div
                                        class="flex items-center gap-2
                                                text-xs text-indigo-500">

                                        <flux:icon.moon class="size-4 shrink-0" />

                                        Continúa hasta el día siguiente.

                                    </div>
                                @endif
                            @else
                                <div
                                    class="flex items-center gap-2
                                            rounded-lg bg-blue-500/10
                                            p-3 text-sm text-blue-500">

                                    <flux:icon.shield-check class="size-5 shrink-0" />

                                    Protección durante todo el día.

                                </div>

                            @endif

                            {{-- Acciones del horario especial --}}

                            <div class="grid grid-cols-2 gap-2">

                                <button type="button" wire:click="closeSpecialSchedule" wire:loading.attr="disabled"
                                    class="flex min-h-11 items-center
                                           justify-center rounded-lg
                                           border border-slate-200
                                           px-3 text-xs font-semibold
                                           dark:border-zinc-700">

                                    Cancelar

                                </button>

                                <button type="button" wire:click="saveSpecialSchedule" wire:loading.attr="disabled"
                                    @disabled(!$specialAllDay && (!$specialStartTime || !$specialEndTime || $specialStartTime === $specialEndTime))
                                    class="flex min-h-11 items-center
                                           justify-center gap-2
                                           rounded-lg bg-blue-600
                                           px-3 text-xs font-semibold
                                           text-white transition
                                           hover:bg-blue-700
                                           disabled:opacity-50">

                                    <flux:icon.check class="size-4" />

                                    Aplicar horario

                                </button>

                            </div>

                            @if (isset($specialSchedules[$editingProtectionDay]))
                                <button type="button"
                                    wire:click="removeSpecialSchedule({{ $editingProtectionDay }})"
                                    wire:loading.attr="disabled"
                                    class="flex min-h-10 w-full
                                           items-center justify-center
                                           gap-2 rounded-lg
                                           text-xs font-medium
                                           text-red-500
                                           hover:bg-red-500/10">

                                    <flux:icon.trash class="size-4" />

                                    Volver al horario general

                                </button>
                            @endif

                        </section>

                    @endif

                    {{-- ====================================== --}}
                    {{-- HORARIO GENERAL --}}
                    {{-- ====================================== --}}

                    <section
                        class="space-y-4 rounded-xl border
                                    border-slate-200 p-4
                                    dark:border-zinc-700">

                        <div class="flex items-center gap-3">

                            <div
                                class="flex size-10 shrink-0
                                        items-center justify-center
                                        rounded-lg bg-teal-500/10
                                        text-teal-600
                                        dark:text-teal-400">

                                <flux:icon.clock class="size-6" />

                            </div>

                            <div>

                                <div class="text-sm font-semibold">

                                    Horario general

                                </div>

                                <div
                                    class="mt-0.5 text-xs
                                            text-slate-500
                                            dark:text-zinc-400">

                                    Para los días sin horario especial.

                                </div>

                            </div>

                        </div>

                        {{-- Todo el día --}}

                        <flux:switch label="Todo el día" description="Protección durante las 24 horas."
                            wire:model.live="protectionAllDay" />

                        {{-- Horas --}}

                        @if (!$protectionAllDay)

                            <div class="grid grid-cols-2 gap-3">

                                <div class="min-w-0 space-y-2">

                                    <div
                                        class="flex items-center gap-1.5
                                                text-xs font-medium
                                                text-emerald-600
                                                dark:text-emerald-400">

                                        <flux:icon.shield-check class="size-4 shrink-0" />

                                        Activar a las

                                    </div>

                                    <flux:input type="time" wire:model.live="protectionStartTime"
                                        aria-label="Hora general de activación" />

                                    @error('protectionStartTime')
                                        <p class="text-xs text-red-500">
                                            {{ $message }}
                                        </p>
                                    @enderror

                                </div>

                                <div class="min-w-0 space-y-2">

                                    <div
                                        class="flex items-center gap-1.5
                                                text-xs font-medium
                                                text-slate-500
                                                dark:text-zinc-400">

                                        <flux:icon.shield-exclamation class="size-4 shrink-0" />

                                        Desactivar a las

                                    </div>

                                    <flux:input type="time" wire:model.live="protectionEndTime"
                                        aria-label="Hora general de desactivación" />

                                    @error('protectionEndTime')
                                        <p class="text-xs text-red-500">
                                            {{ $message }}
                                        </p>
                                    @enderror

                                </div>

                            </div>

                            {{-- Horario nocturno --}}

                            @if ($protectionStartTime && $protectionEndTime && $protectionStartTime > $protectionEndTime)
                                <div
                                    class="flex items-center gap-2
                                            rounded-lg bg-indigo-500/10
                                            p-3 text-xs text-indigo-600
                                            dark:text-indigo-400">

                                    <flux:icon.moon class="size-5 shrink-0" />

                                    La protección continúa hasta
                                    el día siguiente.

                                </div>
                            @endif

                            @if ($protectionStartTime && $protectionStartTime === $protectionEndTime)
                                <p class="text-xs text-amber-500">

                                    Las horas deben ser diferentes.
                                    Para proteger las 24 horas,
                                    activá «Todo el día».

                                </p>
                            @endif
                        @else
                            <div
                                class="flex items-center gap-2
                                        rounded-lg bg-teal-500/10
                                        p-3 text-sm text-teal-600
                                        dark:text-teal-400">

                                <flux:icon.shield-check class="size-5 shrink-0" />

                                Protección durante las 24 horas.

                            </div>

                        @endif

                    </section>

                    {{-- ====================================== --}}
                    {{-- HORARIOS ESPECIALES --}}
                    {{-- ====================================== --}}

                    <section class="space-y-3">

                        <div class="flex items-center
                                    justify-between gap-2">

                            <div class="text-sm font-semibold">

                                Horarios especiales

                            </div>

                            @if (count($specialSchedules) > 0)
                                <span
                                    class="rounded-full
                                             bg-blue-500/10
                                             px-2.5 py-1 text-xs
                                             font-semibold text-blue-500">

                                    {{ count($specialSchedules) }}

                                </span>
                            @endif

                        </div>

                        @forelse ($specialSchedules as $day => $special)
                            @php

                                $specialEnabled = in_array((int) $day, $protectionDays);
                            @endphp

                            <div wire:key="special-schedule-{{ $day }}" @class([
                                'flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-zinc-700',
                            
                                'opacity-50' => !$specialEnabled,
                            ])>

                                <div
                                    class="flex size-10 shrink-0
                                            items-center justify-center
                                            rounded-lg bg-blue-500/10
                                            text-blue-500">

                                    <flux:icon.clock class="size-5" />

                                </div>

                                <div class="min-w-0 flex-1">

                                    <div class="text-sm font-semibold">

                                        {{ $days[$day] ?? '' }}

                                    </div>

                                    <div
                                        class="mt-1 text-xs
                                                text-slate-500
                                                dark:text-zinc-400">

                                        @if ($special['all_day'])
                                            Todo el día
                                        @else
                                            {{ $special['start_time'] }}
                                            –
                                            {{ $special['end_time'] }}

                                            @if ($special['start_time'] > $special['end_time'])
                                                <span>
                                                    (+1 día)
                                                </span>
                                            @endif
                                        @endif

                                        @if (!$specialEnabled)
                                            <span class="text-amber-500">
                                                · Desactivado
                                            </span>
                                        @endif

                                    </div>

                                </div>

                                {{-- Editar --}}

                                <button type="button" wire:click="openSpecialSchedule({{ $day }})"
                                    wire:loading.attr="disabled" title="Editar horario especial"
                                    aria-label="Editar horario especial"
                                    class="flex size-10 shrink-0
                                           items-center justify-center
                                           rounded-lg text-blue-500
                                           transition
                                           hover:bg-blue-500/10">

                                    <flux:icon.pencil-square class="size-5" />

                                </button>

                                {{-- Eliminar --}}

                                <button type="button" wire:click="removeSpecialSchedule({{ $day }})"
                                    wire:loading.attr="disabled" title="Volver al horario general"
                                    aria-label="Volver al horario general"
                                    class="flex size-10 shrink-0
                                           items-center justify-center
                                           rounded-lg text-red-500
                                           transition
                                           hover:bg-red-500/10">

                                    <flux:icon.trash class="size-5" />

                                </button>

                            </div>

                        @empty

                            <div
                                class="rounded-xl border
                                        border-dashed border-slate-200
                                        p-4 text-center
                                        dark:border-zinc-700">

                                <flux:icon.calendar-days
                                    class="mx-auto mb-2 size-7
                                           text-slate-400" />

                                <p
                                    class="text-xs text-slate-500
                                          dark:text-zinc-400">

                                    Todos los días seleccionados
                                    utilizan el horario general.

                                </p>

                            </div>
                        @endforelse

                        {{-- Alternativa a la pulsación prolongada --}}

                        <div x-data="{ customDay: '' }" class="flex items-center gap-2">

                            <select x-model="customDay" aria-label="Día para personalizar"
                                class="min-h-11 min-w-0 flex-1
                                       rounded-lg border
                                       border-slate-200 bg-white
                                       px-3 text-sm
                                       dark:border-zinc-700
                                       dark:bg-zinc-900">

                                <option value="">
                                    Personalizar un día
                                </option>

                                @foreach ($days as $day => $label)
                                    <option value="{{ $day }}">

                                        {{ $label }}

                                    </option>
                                @endforeach

                            </select>

                            <button type="button" x-bind:disabled="!customDay"
                                x-on:click="
                                    if (customDay) {
                                        $wire.openSpecialSchedule(
                                            Number(customDay)
                                        );

                                        customDay = '';
                                    }
                                "
                                wire:loading.attr="disabled"
                                class="flex min-h-11 items-center
                                       justify-center gap-2
                                       rounded-lg border
                                       border-blue-500/30
                                       bg-blue-500/5 px-3
                                       text-xs font-semibold
                                       text-blue-500
                                       disabled:opacity-40">

                                <flux:icon.plus class="size-4" />

                                Configurar

                            </button>

                        </div>

                    </section>

                    {{-- ====================================== --}}
                    {{-- HORARIOS AVANZADOS --}}
                    {{-- ====================================== --}}

                    @if ($hasAdvancedSchedules)
                        <div
                            class="space-y-3 rounded-xl border
                                    border-amber-500/20
                                    bg-amber-500/10 p-4">

                            <div
                                class="flex items-start gap-2
                                        text-amber-600
                                        dark:text-amber-400">

                                <flux:icon.exclamation-triangle class="size-5 shrink-0" />

                                <div>

                                    <div class="text-sm font-semibold">

                                        Horarios avanzados

                                    </div>

                                    <p
                                        class="mt-1 text-xs
                                              leading-relaxed">

                                        Esta cámara tiene varias franjas
                                        horarias para un mismo día.

                                        Si guardás esta configuración,
                                        quedará una sola franja de
                                        activación por día.

                                    </p>

                                </div>

                            </div>

                            <flux:checkbox label="Confirmar simplificación de horarios"
                                wire:model.live="replaceAdvancedSchedules" />

                            @error('replaceAdvancedSchedules')
                                <p class="text-xs text-red-500">
                                    {{ $message }}
                                </p>
                            @enderror

                        </div>
                    @endif

                    {{-- ====================================== --}}
                    {{-- RESUMEN SEMANAL --}}
                    {{-- ====================================== --}}

                    <section
                        class="space-y-3 rounded-xl border
                                    border-slate-200 bg-slate-50
                                    p-4 dark:border-zinc-700
                                    dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.calendar-days
                                class="size-5 text-teal-600
                                       dark:text-teal-400" />

                            <div class="text-sm font-semibold">

                                Tu semana de protección

                            </div>

                        </div>

                        <div
                            class="divide-y divide-slate-200
                                    dark:divide-zinc-700">

                            @foreach ($days as $day => $label)
                                @php

                                    $enabled = in_array($day, $protectionDays);

                                    $special = $specialSchedules[$day] ?? null;

                                    $allDay = $special !== null ? $special['all_day'] : $protectionAllDay;

                                    $startTime = $special['start_time'] ?? $protectionStartTime;

                                    $endTime = $special['end_time'] ?? $protectionEndTime;

                                @endphp

                                <div
                                    class="flex min-h-10
                                            items-center gap-2 py-2">

                                    <span @class([
                                        'size-2.5 shrink-0 rounded-full',
                                    
                                        'bg-blue-500' => $enabled && $special !== null,
                                    
                                        'bg-teal-500' => $enabled && $special === null,
                                    
                                        'bg-slate-300 dark:bg-zinc-600' => !$enabled,
                                    ])></span>

                                    <span
                                        class="flex-1 text-xs
                                                 font-medium">

                                        {{ $label }}

                                    </span>

                                    @if (!$enabled)
                                        <span
                                            class="text-xs
                                                     text-slate-400">

                                            Sin inicio programado

                                        </span>
                                    @elseif ($allDay)
                                        <span @class([
                                            'text-xs font-semibold',
                                        
                                            'text-blue-500' => $special !== null,
                                        
                                            'text-teal-600 dark:text-teal-400' => $special === null,
                                        ])>

                                            Todo el día

                                        </span>
                                    @else
                                        <span @class([
                                            'text-xs font-semibold tabular-nums',
                                        
                                            'text-blue-500' => $special !== null,
                                        
                                            'text-teal-600 dark:text-teal-400' => $special === null,
                                        ])>

                                            {{ $startTime }}
                                            –
                                            {{ $endTime }}

                                            @if ($startTime > $endTime)
                                                <span class="text-[10px]">
                                                    (+1 día)
                                                </span>
                                            @endif

                                        </span>
                                    @endif

                                    {{-- Acceso rápido al horario --}}

                                    <button type="button" wire:click="openSpecialSchedule({{ $day }})"
                                        wire:loading.attr="disabled" title="Personalizar {{ $label }}"
                                        aria-label="Personalizar {{ $label }}"
                                        class="flex size-8 shrink-0
                                               items-center justify-center
                                               rounded-lg text-slate-400
                                               transition
                                               hover:bg-blue-500/10
                                               hover:text-blue-500">

                                        <flux:icon.pencil-square class="size-4" />

                                    </button>

                                </div>
                            @endforeach

                        </div>

                        <p
                            class="text-[11px] leading-relaxed
                                  text-slate-500
                                  dark:text-zinc-400">

                            Los horarios nocturnos pueden continuar
                            durante la madrugada del día siguiente,
                            aunque ese día no esté seleccionado.

                        </p>

                    </section>

                </div>

            @endif

            {{-- ========================================== --}}
            {{-- INFORMACIÓN GENERAL --}}
            {{-- ========================================== --}}

            <div
                class="flex items-start gap-2
                        text-xs leading-relaxed
                        text-slate-500 dark:text-zinc-400">

                <flux:icon.information-circle class="mt-0.5 size-4 shrink-0" />

                <span>

                    Los horarios se aplican cuando la protección
                    está habilitada. No interrumpen el video
                    en vivo ni las grabaciones de la cámara.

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
                            $editingProtectionDay !== null ||
                            (!$protectionAllDay &&
                                (!$protectionStartTime || !$protectionEndTime || $protectionStartTime === $protectionEndTime)) ||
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
