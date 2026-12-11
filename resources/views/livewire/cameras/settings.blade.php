<div>
    <flux:modal name="camera-settings" class="w-full max-w-4xl">
        @if ($cameraId)

            <div class="space-y-5">

                {{-- Encabezado --}}
                <div class="flex items-center gap-3 pr-8">

                    <div
                        class="flex size-12 shrink-0 items-center justify-center
                                rounded-xl bg-blue-500/10 text-blue-500">

                        <flux:icon.video-camera class="size-6" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <flux:heading size="xl">
                            Configuración de cámara
                        </flux:heading>

                        <flux:subheading>
                            {{ $cameraName }}
                        </flux:subheading>

                    </div>

                </div>

                {{-- Estado actual --}}
                <div class="flex flex-wrap items-center gap-2">

                    <flux:badge size="sm" :color="($summary['camera_active'] ?? false) ? 'green' : 'zinc'">
                        {{ $summary['camera_active'] ?? false ? 'Cámara habilitada' : 'Cámara deshabilitada' }}
                    </flux:badge>

                    <flux:badge size="sm" :color="($summary['protected'] ?? false) ? 'green' : 'zinc'">
                        {{ $summary['status_label'] ?? 'Sin configurar' }}
                    </flux:badge>

                </div>

                {{-- Navegación --}}
                <div
                    class="flex gap-1 overflow-x-auto border-b
                            border-zinc-200 dark:border-zinc-700">

                    @foreach ([
        'general' => ['General', 'cog-6-tooth'],
        'protection' => ['Protección', 'shield-check'],
        'events' => ['Eventos', 'bolt'],
        'alerts' => ['Alertas', 'bell'],
        'recording' => ['Grabación', 'video-camera'],
        'siren' => ['Sirena', 'speaker-wave'],
    ] as $tab => [$label, $icon])
                        <button type="button" wire:click="setTab('{{ $tab }}')" @class([
                            'flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition',
                            'border-blue-500 text-blue-500' => $activeTab === $tab,
                            'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-white' =>
                                $activeTab !== $tab,
                        ])>
                            <flux:icon :name="$icon" class="size-4" />

                            {{ $label }}

                        </button>
                    @endforeach

                </div>

                {{-- Mensajes --}}
                @if ($successMessage)
                    <div
                        class="flex items-center gap-3 rounded-lg
                                border border-green-500/20
                                bg-green-500/10 p-3 text-sm text-green-600
                                dark:text-green-400">

                        <flux:icon.check-circle class="size-5 shrink-0" />

                        {{ $successMessage }}

                    </div>
                @endif

                @if ($errorMessage)
                    <div
                        class="flex items-center gap-3 rounded-lg
                                border border-red-500/20
                                bg-red-500/10 p-3 text-sm text-red-500">

                        <flux:icon.exclamation-triangle class="size-5 shrink-0" />

                        {{ $errorMessage }}

                    </div>
                @endif

                {{-- Errores de validación --}}
                @if ($errors->any())

                    <div
                        class="rounded-lg border border-red-500/20
                                bg-red-500/10 p-3 text-sm text-red-500">

                        <div class="mb-1 font-medium">
                            Revisá la configuración
                        </div>

                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach

                    </div>

                @endif

                {{-- Contenido --}}
                <div class="max-h-[60vh] min-h-[320px]
                            overflow-y-auto pr-1">

                    {{-- ========================================== --}}
                    {{-- GENERAL --}}
                    {{-- ========================================== --}}

                    @if ($activeTab === 'general')

                        <form wire:submit="saveGeneral" class="space-y-5">

                            <div class="grid gap-4 sm:grid-cols-2">

                                <flux:input label="Nombre de la cámara" wire:model="general.name" />

                                <flux:input label="Ubicación" wire:model="general.location"
                                    placeholder="Ej. Entrada principal" />

                            </div>

                            <flux:textarea label="Descripción" wire:model="general.description" rows="2" />

                            {{-- Estado operativo --}}
                            <div
                                class="rounded-xl border border-zinc-200
                                        p-4 dark:border-zinc-700">

                                <div class="flex items-center justify-between gap-4">

                                    <div>

                                        <flux:heading>
                                            Estado de la cámara
                                        </flux:heading>

                                        <flux:text class="mt-1">
                                            Habilita o deshabilita las transmisiones
                                            de esta cámara.
                                        </flux:text>

                                    </div>

                                    @if ($general['is_active'] ?? false)
                                        <flux:button type="button" variant="danger" size="sm"
                                            wire:click="setCameraActive(false)"
                                            wire:confirm="¿Deshabilitar esta cámara? Se interrumpirán sus transmisiones."
                                            wire:loading.attr="disabled" wire:target="setCameraActive">
                                            Deshabilitar
                                        </flux:button>
                                    @else
                                        <flux:button type="button" variant="primary" size="sm"
                                            wire:click="setCameraActive(true)" wire:loading.attr="disabled"
                                            wire:target="setCameraActive">
                                            Habilitar
                                        </flux:button>
                                    @endif

                                </div>

                            </div>

                            {{-- Capacidades --}}
                            <div class="space-y-3">

                                <div>

                                    <flux:heading>
                                        Capacidades de la cámara
                                    </flux:heading>

                                    <flux:text>
                                        Indicá las funciones que admite el dispositivo.
                                    </flux:text>

                                </div>

                                <div class="grid gap-3 sm:grid-cols-2">

                                    @foreach ([
        'has_audio' => 'Audio',
        'supports_ptz' => 'Movimiento PTZ',
        'supports_motion_detection' => 'Detección de movimiento',
        'supports_person_detection' => 'Detección de personas',
        'supports_vehicle_detection' => 'Detección de vehículos',
        'supports_siren' => 'Sirena',
        'supports_light' => 'Luz disuasoria',
    ] as $field => $label)
                                        <div
                                            class="rounded-lg border border-zinc-200
                                                    p-3 dark:border-zinc-700">

                                            <flux:switch :label="$label"
                                                wire:model="general.{{ $field }}" />

                                        </div>
                                    @endforeach

                                </div>

                            </div>

                            <div class="flex justify-end">

                                <flux:button type="submit" variant="primary" icon="check">
                                    Guardar cambios
                                </flux:button>

                            </div>

                        </form>

                        {{-- ========================================== --}}
                        {{-- PROTECCIÓN --}}
                        {{-- ========================================== --}}
                    @elseif ($activeTab === 'protection')
                        <form wire:submit="saveProtection" class="space-y-5">

                            <div
                                class="rounded-xl border border-zinc-200
                                        p-4 dark:border-zinc-700">

                                <flux:switch label="Protección habilitada"
                                    description="Procesar detecciones sin interrumpir el video en vivo."
                                    wire:model.live="protection.is_enabled" />

                            </div>

                            {{-- Pausa temporal --}}
                            <div
                                class="space-y-3 rounded-xl border
                                        border-zinc-200 p-4 dark:border-zinc-700">

                                <flux:heading>
                                    Pausa temporal
                                </flux:heading>

                                @if (!empty($protection['paused_until']) && \Illuminate\Support\Carbon::parse($protection['paused_until'])->isFuture())

                                    <div
                                        class="rounded-lg bg-amber-500/10
                                                p-3 text-sm text-amber-600
                                                dark:text-amber-400">

                                        La protección tiene una pausa vigente.

                                    </div>

                                    <flux:button type="button" icon="play" wire:click="resumeProtection">
                                        Reanudar protección
                                    </flux:button>
                                @elseif ($summary['enabled'] ?? false)
                                    <flux:text>
                                        Suspender temporalmente las acciones de protección.
                                    </flux:text>

                                    <div class="flex flex-wrap gap-2">

                                        @foreach ([
        15 => '15 min',
        30 => '30 min',
        60 => '1 hora',
        120 => '2 horas',
        480 => '8 horas',
        1440 => '24 horas',
    ] as $minutes => $label)
                                            <flux:button type="button" size="sm"
                                                wire:click="pauseProtection({{ $minutes }})"
                                                wire:loading.attr="disabled" wire:target="pauseProtection">
                                                {{ $label }}
                                            </flux:button>
                                        @endforeach

                                    </div>
                                @else
                                    <flux:text>
                                        Primero guardá la protección como habilitada.
                                    </flux:text>

                                @endif

                            </div>

                            {{-- Modalidad --}}
                            <flux:radio.group label="Modalidad de protección" wire:model.live="protection.mode">

                                <flux:radio value="always" label="Todo el día"
                                    description="Protección durante las 24 horas." />

                                <flux:radio value="scheduled" label="Por horarios"
                                    description="Protección durante días y horarios específicos." />

                            </flux:radio.group>

                            {{-- Horarios --}}
                            @if (($protection['mode'] ?? '') === 'scheduled')

                                <div class="space-y-3">

                                    <div
                                        class="flex flex-wrap items-center
                                                justify-between gap-2">

                                        <flux:heading>
                                            Horarios de protección
                                        </flux:heading>

                                        <div class="flex flex-wrap gap-2">

                                            <flux:button type="button" size="sm" wire:click="addWeeklySchedule">
                                                Toda la semana
                                            </flux:button>

                                            <flux:button type="button" size="sm" icon="plus"
                                                wire:click="addSchedule">
                                                Agregar
                                            </flux:button>

                                        </div>

                                    </div>

                                    @forelse ($schedules as $index => $schedule)
                                        <div wire:key="protection-schedule-{{ $index }}"
                                            class="grid grid-cols-2 items-end gap-3
                                                   rounded-lg border border-zinc-200
                                                   p-3 dark:border-zinc-700
                                                   sm:grid-cols-[1.4fr_1fr_1fr_auto_auto]">

                                            <flux:select label="Día"
                                                wire:model="schedules.{{ $index }}.day_of_week">
                                                @foreach ($days as $day => $label)
                                                    <flux:select.option value="{{ $day }}">
                                                        {{ $label }}
                                                    </flux:select.option>
                                                @endforeach
                                            </flux:select>

                                            <flux:input type="time" label="Desde"
                                                wire:model="schedules.{{ $index }}.start_time" />

                                            <flux:input type="time" label="Hasta"
                                                wire:model="schedules.{{ $index }}.end_time" />

                                            <div class="pb-2">

                                                <flux:switch wire:model="schedules.{{ $index }}.is_active"
                                                    label="Activo" />

                                            </div>

                                            <flux:button type="button" variant="ghost" icon="trash"
                                                class="text-red-500" wire:click="removeSchedule({{ $index }})"
                                                aria-label="Eliminar horario" />

                                        </div>

                                    @empty

                                        <div
                                            class="rounded-lg border border-dashed
                                                    border-zinc-300 p-6 text-center
                                                    dark:border-zinc-700">

                                            <flux:text>
                                                No hay horarios configurados.
                                            </flux:text>

                                        </div>
                                    @endforelse

                                    <flux:text class="text-xs">
                                        Podés configurar varias franjas por día.
                                        Los horarios pueden cruzar la medianoche.
                                    </flux:text>

                                </div>

                            @endif

                            <flux:input type="number" min="0" max="86400"
                                label="Intervalo general entre alertas (segundos)"
                                description="Utilizá 0 para no aplicar intervalo."
                                wire:model="protection.cooldown_seconds" />

                            <div class="flex justify-end">

                                <flux:button type="submit" variant="primary" icon="check">
                                    Guardar protección
                                </flux:button>

                            </div>

                        </form>

                        {{-- ========================================== --}}
                        {{-- EVENTOS --}}
                        {{-- ========================================== --}}
                    @elseif ($activeTab === 'events')
                        <form wire:submit="saveEvents" class="space-y-4">

                            <div>

                                <flux:heading>
                                    Detecciones y acciones
                                </flux:heading>

                                <flux:text>
                                    Seleccioná qué eventos atender y qué acciones
                                    deberá realizar Atalaya.
                                </flux:text>

                            </div>

                            @forelse ($eventTypes as $index => $event)
                                <div wire:key="event-type-{{ $event['event_type'] }}"
                                    class="space-y-4 rounded-xl border
                                           border-zinc-200 p-4 dark:border-zinc-700">

                                    <div class="flex items-center justify-between gap-3">

                                        <div>

                                            <flux:heading>
                                                {{ $event['label'] }}
                                            </flux:heading>

                                            @if (!($event['supported'] ?? false))
                                                <flux:badge color="amber" size="sm">
                                                    No compatible actualmente
                                                </flux:badge>
                                            @endif

                                        </div>

                                        <flux:switch wire:model.live="eventTypes.{{ $index }}.is_enabled"
                                            :disabled="!($event['supported'] ?? false) && !($event['is_enabled'] ?? false)"
                                            aria-label="Habilitar evento" />

                                    </div>

                                    @if ($event['is_enabled'] ?? false)
                                        <div
                                            class="grid gap-3 border-t
                                                    border-zinc-200 pt-4
                                                    dark:border-zinc-700
                                                    sm:grid-cols-3">

                                            <flux:checkbox label="Enviar alerta"
                                                wire:model="eventTypes.{{ $index }}.notify" />

                                            <flux:checkbox label="Generar clip"
                                                wire:model="eventTypes.{{ $index }}.trigger_recording" />

                                            @if ($summary['supports_siren'] ?? false)
                                                <flux:checkbox label="Activar sirena"
                                                    wire:model="eventTypes.{{ $index }}.trigger_siren" />
                                            @endif

                                        </div>

                                        <flux:input type="number" min="0" max="86400"
                                            label="Intervalo personalizado (segundos)"
                                            placeholder="Utilizar intervalo general"
                                            wire:model="eventTypes.{{ $index }}.cooldown_seconds" />
                                    @endif

                                </div>

                            @empty

                                <div
                                    class="rounded-xl border border-dashed
                                            border-zinc-300 p-8 text-center
                                            dark:border-zinc-700">

                                    <flux:icon.bolt class="mx-auto mb-3 size-8 text-zinc-400" />

                                    <flux:heading>
                                        Sin detecciones configurables
                                    </flux:heading>

                                    <flux:text class="mt-2">
                                        Configurá las capacidades de la cámara
                                        desde la pestaña General.
                                    </flux:text>

                                    <flux:button type="button" class="mt-4" wire:click="setTab('general')">
                                        Configurar capacidades
                                    </flux:button>

                                </div>
                            @endforelse

                            @if ($eventTypes !== [])
                                <div class="flex justify-end">

                                    <flux:button type="submit" variant="primary" icon="check">
                                        Guardar eventos
                                    </flux:button>

                                </div>
                            @endif

                        </form>

                        {{-- ========================================== --}}
                        {{-- ALERTAS --}}
                        {{-- ========================================== --}}
                    @elseif ($activeTab === 'alerts')
                        <div class="space-y-5">

                            {{-- Contenido de la alerta --}}
                            <form wire:submit="saveAlerts" class="space-y-4">

                                <div
                                    class="space-y-4 rounded-xl border
                                            border-zinc-200 p-4
                                            dark:border-zinc-700">

                                    <flux:heading>
                                        Contenido de las alertas
                                    </flux:heading>

                                    <flux:switch label="Adjuntar imagen del evento"
                                        description="Incluir la captura de la detección."
                                        wire:model="protection.include_snapshot" />

                                    <flux:switch label="Incluir enlace al video"
                                        description="Permitir consultar el clip asociado al evento."
                                        wire:model="protection.include_clip" />

                                    <div class="flex justify-end">

                                        <flux:button type="submit" size="sm" variant="primary">
                                            Guardar preferencias
                                        </flux:button>

                                    </div>

                                </div>

                            </form>

                            {{-- Destinatarios --}}
                            <div class="space-y-3">

                                <div class="flex items-center justify-between">

                                    <flux:heading>
                                        Destinatarios
                                    </flux:heading>

                                    <flux:badge size="sm">
                                        {{ count($recipients) }}
                                    </flux:badge>

                                </div>

                                @forelse ($recipients as $recipient)
                                    <div wire:key="recipient-{{ $recipient['id'] }}"
                                        class="flex flex-wrap items-center gap-3
                                               rounded-lg border border-zinc-200
                                               p-3 dark:border-zinc-700">

                                        <div
                                            class="flex size-10 shrink-0
                                                    items-center justify-center
                                                    rounded-lg bg-zinc-100
                                                    dark:bg-zinc-800">

                                            <flux:icon
                                                :name="match($recipient['channel']) {
                                                    'whatsapp' => 'chat-bubble-left-right',
                                                    'email' => 'envelope',
                                                    'webhook' => 'link',
                                                    default => 'bell',
                                                }"
                                                class="size-5" />

                                        </div>

                                        <div class="min-w-0 flex-1">

                                            <div class="truncate text-sm font-medium">

                                                {{ $recipient['name'] ?: $recipient['user_name'] ?: 'Destinatario' }}

                                            </div>

                                            <div class="break-all text-xs text-zinc-500">

                                                {{ $channelLabels[$recipient['channel']] ?? $recipient['channel'] }}

                                                @if ($recipient['destination'])
                                                    · {{ $recipient['destination'] }}
                                                @endif

                                            </div>

                                        </div>

                                        <flux:badge size="sm" :color="$recipient['is_active'] ? 'green' : 'zinc'">
                                            {{ $recipient['is_active'] ? 'Activo' : 'Inactivo' }}
                                        </flux:badge>

                                        <div class="flex items-center gap-1">

                                            <flux:button type="button" variant="ghost" size="sm"
                                                icon="power" wire:click="toggleRecipient({{ $recipient['id'] }})"
                                                aria-label="Cambiar estado" />

                                            <flux:button type="button" variant="ghost" size="sm"
                                                icon="pencil-square"
                                                wire:click="editRecipient({{ $recipient['id'] }})"
                                                aria-label="Editar destinatario" />

                                            <flux:button type="button" variant="ghost" size="sm"
                                                icon="trash" class="text-red-500"
                                                wire:click="deleteRecipient({{ $recipient['id'] }})"
                                                wire:confirm="¿Eliminar este destinatario?"
                                                aria-label="Eliminar destinatario" />

                                        </div>

                                    </div>

                                @empty

                                    <div
                                        class="rounded-lg border border-dashed
                                                border-zinc-300 p-5 text-center
                                                dark:border-zinc-700">

                                        <flux:text>
                                            Todavía no hay destinatarios.
                                        </flux:text>

                                    </div>
                                @endforelse

                            </div>

                            {{-- Formulario de destinatario --}}
                            <form wire:submit="saveRecipient"
                                class="space-y-4 rounded-xl border border-zinc-200
                                       bg-zinc-50 p-4 dark:border-zinc-700
                                       dark:bg-zinc-800/40">

                                <flux:heading>

                                    {{ $editingRecipientId ? 'Editar destinatario' : 'Agregar destinatario' }}

                                </flux:heading>

                                <div class="grid gap-4 sm:grid-cols-2">

                                    <flux:input label="Nombre" placeholder="Ej. Propietario"
                                        wire:model="recipientForm.name" />

                                    <flux:select label="Canal de notificación"
                                        wire:model.live="recipientForm.channel">

                                        @foreach ($channelLabels as $channel => $label)
                                            <flux:select.option value="{{ $channel }}">
                                                {{ $label }}
                                            </flux:select.option>
                                        @endforeach

                                    </flux:select>

                                </div>

                                @if (($recipientForm['channel'] ?? '') === 'whatsapp')
                                    <flux:input label="Número de WhatsApp" type="tel" placeholder="+54 9 345 ..."
                                        wire:model="recipientForm.destination" />
                                @elseif (($recipientForm['channel'] ?? '') === 'email')
                                    <flux:input label="Correo electrónico" type="email"
                                        placeholder="correo@ejemplo.com" wire:model="recipientForm.destination" />
                                @elseif (($recipientForm['channel'] ?? '') === 'webhook')
                                    <flux:input label="URL del webhook" type="url" placeholder="https://..."
                                        wire:model="recipientForm.destination" />
                                @endif

                                <flux:select label="Usuario asociado" wire:model="recipientForm.user_id">

                                    <flux:select.option value="">
                                        Sin usuario asociado
                                    </flux:select.option>

                                    @foreach ($availableUsers as $user)
                                        <flux:select.option value="{{ $user['id'] }}">
                                            {{ $user['name'] }}
                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                                <flux:switch label="Destinatario habilitado" wire:model="recipientForm.is_active" />

                                <div class="flex justify-end gap-2">

                                    @if ($editingRecipientId)
                                        <flux:button type="button" variant="ghost" wire:click="resetRecipientForm">
                                            Cancelar edición
                                        </flux:button>
                                    @endif

                                    <flux:button type="submit" variant="primary"
                                        :icon="$editingRecipientId ? 'check' : 'plus'">

                                        {{ $editingRecipientId ? 'Guardar destinatario' : 'Agregar destinatario' }}

                                    </flux:button>

                                </div>

                            </form>

                        </div>

                        {{-- ========================================== --}}
                        {{-- GRABACIÓN --}}
                        {{-- ========================================== --}}
                    @elseif ($activeTab === 'recording')
                        <form wire:submit="saveRecording" class="space-y-5">

                            <div
                                class="rounded-xl border border-zinc-200
                                        p-4 dark:border-zinc-700">

                                <flux:switch label="Política de grabación habilitada"
                                    wire:model.live="recording.is_active" />

                            </div>

                            <flux:select label="Modalidad de grabación" wire:model.live="recording.mode">

                                @foreach ($recordingModes as $mode => $label)
                                    <flux:select.option value="{{ $mode }}">
                                        {{ $label }}
                                    </flux:select.option>
                                @endforeach

                            </flux:select>

                            {{-- Calidad y almacenamiento --}}
                            <div class="grid gap-4 sm:grid-cols-2">

                                <flux:select label="Calidad de grabación" wire:model="recording.camera_stream_id">

                                    <flux:select.option value="">
                                        Stream predeterminado
                                    </flux:select.option>

                                    @foreach ($availableStreams as $stream)
                                        <flux:select.option value="{{ $stream['id'] }}">

                                            {{ $stream['label'] }}

                                            {{ $stream['is_default_recording'] ? '(Predeterminado)' : '' }}

                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                                <flux:select label="Almacenamiento" wire:model="recording.storage_location_id">

                                    <flux:select.option value="">
                                        Seleccionar almacenamiento
                                    </flux:select.option>

                                    @foreach ($availableStorageLocations as $storage)
                                        <flux:select.option value="{{ $storage['id'] }}">

                                            {{ $storage['name'] }}
                                            ({{ strtoupper($storage['driver']) }})
                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                            </div>

                            @if ($availableStorageLocations === [])
                                <div
                                    class="rounded-lg bg-amber-500/10 p-3
                                            text-sm text-amber-600
                                            dark:text-amber-400">

                                    No hay almacenamientos habilitados.
                                    Debés configurar uno antes de guardar
                                    la política de grabación.

                                </div>
                            @endif

                            {{-- Grabación por eventos --}}
                            @if (($recording['mode'] ?? '') === 'event')

                                <div
                                    class="space-y-4 rounded-xl border
                                            border-zinc-200 p-4
                                            dark:border-zinc-700">

                                    <flux:heading>
                                        Grabación por detecciones
                                    </flux:heading>

                                    <div class="flex flex-wrap gap-2">

                                        @forelse ($recording['event_types'] ?? [] as $type)
                                            <flux:badge color="blue">

                                                {{ $availableEventTypes[$type] ?? $type }}

                                            </flux:badge>

                                        @empty

                                            <flux:text>
                                                No hay eventos de grabación seleccionados.
                                            </flux:text>
                                        @endforelse

                                    </div>

                                    <flux:button type="button" size="sm" icon="cog-6-tooth"
                                        wire:click="setTab('events')">
                                        Configurar eventos
                                    </flux:button>

                                    <div class="grid gap-4 sm:grid-cols-2">

                                        <flux:input type="number" min="0" max="300"
                                            label="Segundos previos al evento"
                                            wire:model="recording.pre_event_seconds" />

                                        <flux:input type="number" min="1" max="3600"
                                            label="Segundos posteriores al evento"
                                            wire:model="recording.post_event_seconds" />

                                    </div>

                                    <flux:text class="text-xs">
                                        La grabación previa requiere disponer
                                        de video almacenado o un búfer activo.
                                    </flux:text>

                                </div>

                            @endif

                            {{-- Grabación programada --}}
                            @if (($recording['mode'] ?? '') === 'scheduled')

                                <div class="space-y-3">

                                    <div class="flex items-center justify-between">

                                        <flux:heading>
                                            Horarios de grabación
                                        </flux:heading>

                                        <flux:button type="button" size="sm" icon="plus"
                                            wire:click="addRecordingSchedule">
                                            Agregar
                                        </flux:button>

                                    </div>

                                    @forelse ($recording['schedule'] ?? [] as $index => $schedule)
                                        <div wire:key="recording-schedule-{{ $index }}"
                                            class="grid grid-cols-2 items-end gap-3
                                                   rounded-lg border border-zinc-200
                                                   p-3 dark:border-zinc-700
                                                   sm:grid-cols-[1.4fr_1fr_1fr_auto]">

                                            <flux:select label="Día"
                                                wire:model="recording.schedule.{{ $index }}.day_of_week">

                                                @foreach ($days as $day => $label)
                                                    <flux:select.option value="{{ $day }}">
                                                        {{ $label }}
                                                    </flux:select.option>
                                                @endforeach

                                            </flux:select>

                                            <flux:input type="time" label="Desde"
                                                wire:model="recording.schedule.{{ $index }}.start_time" />

                                            <flux:input type="time" label="Hasta"
                                                wire:model="recording.schedule.{{ $index }}.end_time" />

                                            <flux:button type="button" variant="ghost" icon="trash"
                                                class="text-red-500"
                                                wire:click="removeRecordingSchedule({{ $index }})"
                                                aria-label="Eliminar horario" />

                                        </div>

                                    @empty

                                        <flux:text>
                                            No hay horarios de grabación.
                                        </flux:text>
                                    @endforelse

                                </div>

                            @endif

                            {{-- Retención y formatos --}}
                            <div class="grid gap-4 sm:grid-cols-2">

                                <flux:input type="number" min="1" max="3650" label="Retención (días)"
                                    wire:model="recording.retention_days" />

                                <flux:input type="number" min="1" max="3600"
                                    label="Duración del segmento (segundos)"
                                    wire:model="recording.segment_duration_seconds" />

                                <flux:select label="Motor de grabación" wire:model.live="recording.engine">

                                    @foreach ($recordingEngines as $engine => $label)
                                        <flux:select.option value="{{ $engine }}">
                                            {{ $label }}
                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                                <flux:select label="Formato de video" wire:model="recording.container">

                                    @foreach ($recordingContainers as $container => $label)
                                        <flux:select.option value="{{ $container }}"
                                            :disabled="($recording['engine'] ?? '') === 'mediamtx' && $container === 'mp4'">
                                            {{ $label }}
                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                            </div>

                            @if ($summary['has_audio'] ?? false)
                                <flux:switch label="Incluir audio en las grabaciones"
                                    wire:model="recording.record_audio" />
                            @endif

                            <div class="flex justify-end">

                                <flux:button type="submit" variant="primary" icon="check">
                                    Guardar grabación
                                </flux:button>

                            </div>

                        </form>

                        {{-- ========================================== --}}
                        {{-- SIRENA --}}
                        {{-- ========================================== --}}
                    @elseif ($activeTab === 'siren')
                        <div class="space-y-5">

                            @if ($summary['supports_siren'] ?? false)
                                <form wire:submit="saveSiren" class="space-y-5">

                                    <div
                                        class="flex items-center gap-3 rounded-xl
                                                border border-zinc-200 p-4
                                                dark:border-zinc-700">

                                        <div
                                            class="flex size-12 shrink-0
                                                    items-center justify-center
                                                    rounded-xl bg-green-500/10
                                                    text-green-500">

                                            <flux:icon.speaker-wave class="size-6" />

                                        </div>

                                        <div>

                                            <flux:heading>
                                                Sirena compatible
                                            </flux:heading>

                                            <flux:text>
                                                La cámara está configurada
                                                como compatible con sirena.
                                            </flux:text>

                                        </div>

                                    </div>

                                    <flux:switch label="Activar sirena automáticamente"
                                        description="Activar la sirena cuando un evento autorizado lo solicite."
                                        wire:model="protection.auto_siren" />

                                    <flux:input type="number" min="1" max="120"
                                        label="Duración de la sirena (segundos)"
                                        wire:model="protection.siren_duration_seconds" />

                                    <div
                                        class="rounded-lg bg-zinc-100 p-3
                                                text-sm text-zinc-600
                                                dark:bg-zinc-800
                                                dark:text-zinc-400">

                                        Los eventos que activan la sirena
                                        se seleccionan desde la pestaña Eventos.

                                    </div>

                                    <div class="flex justify-end">

                                        <flux:button type="submit" variant="primary" icon="check">
                                            Guardar sirena
                                        </flux:button>

                                    </div>

                                </form>
                            @else
                                <div
                                    class="rounded-xl border border-dashed
                                            border-zinc-300 p-8 text-center
                                            dark:border-zinc-700">

                                    <flux:icon.speaker-x-mark class="mx-auto mb-4 size-10 text-zinc-400" />

                                    <flux:heading>
                                        Sirena no disponible
                                    </flux:heading>

                                    <flux:text class="mt-2">
                                        Esta cámara no está configurada
                                        como compatible con sirena.
                                    </flux:text>

                                    <flux:button type="button" class="mt-4" wire:click="setTab('general')">
                                        Revisar capacidades
                                    </flux:button>

                                </div>
                            @endif

                        </div>

                    @endif

                </div>

                {{-- Pie del modal --}}
                <div
                    class="flex items-center justify-between gap-3
                            border-t border-zinc-200 pt-4
                            dark:border-zinc-700">

                    <div class="text-xs text-zinc-500">
                        Cada sección se guarda independientemente.
                    </div>

                    <flux:modal.close>

                        <flux:button variant="ghost">
                            Cerrar
                        </flux:button>

                    </flux:modal.close>

                </div>

            </div>

        @endif

    </flux:modal>
</div>
