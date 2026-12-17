<div class="space-y-4">

    <div>
        <flux:heading>
            Recepción de eventos HTTP
        </flux:heading>

        <flux:text class="mt-1 text-xs">
            Permite recibir eventos de alarma directamente
            desde el dispositivo, independientemente del tipo
            de conexión configurado.
        </flux:text>
    </div>

    @if (session()->has('webhook-success'))
        <div
            class="flex items-center gap-2 rounded-lg
                    bg-green-50 p-3 text-sm text-green-700
                    dark:bg-green-950 dark:text-green-300">

            <flux:icon.check-circle class="size-5 shrink-0" />

            {{ session('webhook-success') }}

        </div>
    @endif

    @if (!$deviceId)

        <div
            class="rounded-lg border border-dashed
                    border-zinc-300 p-4 text-sm text-zinc-500
                    dark:border-zinc-700 dark:text-zinc-400">

            Guardá el dispositivo y volvé a editarlo
            para generar su webhook.

        </div>
    @else
        @php
            $webhook = $this->deviceWebhook;

            $isDahua = $brand === 'dahua';

            $requiresRegeneration = $isDahua && ($webhook['requires_token_regeneration'] ?? false);
        @endphp

        @if (!$webhook)

            <div
                class="space-y-3 rounded-xl border
                        border-zinc-200 p-4
                        dark:border-zinc-700">

                <div class="flex items-start gap-3">

                    <flux:icon.link class="mt-0.5 size-5 shrink-0 text-zinc-500" />

                    <div>

                        <flux:heading>
                            Webhook sin configurar
                        </flux:heading>

                        <flux:text class="mt-1 text-xs">
                            Generá una configuración única para recibir
                            los eventos de este dispositivo.
                        </flux:text>

                    </div>

                </div>

                <flux:button type="button" variant="primary" icon="plus" wire:click="generateDeviceWebhook"
                    wire:loading.attr="disabled">

                    Generar webhook

                </flux:button>

            </div>
        @else
            <div
                class="space-y-4 rounded-xl border
                        border-zinc-200 p-4
                        dark:border-zinc-700">

                {{-- ESTADO --}}

                <div class="flex flex-wrap items-center
                            justify-between gap-3">

                    <div class="flex items-center gap-2">

                        <flux:icon.link class="size-5 text-zinc-500" />

                        <flux:heading>
                            Webhook {{ $isDahua ? 'Dahua' : 'Hikvision' }}
                        </flux:heading>

                    </div>

                    <flux:badge size="sm" :color="$webhook['is_enabled'] ? 'green' : 'zinc'">

                        {{ $webhook['is_enabled'] ? 'Habilitado' : 'Deshabilitado' }}

                    </flux:badge>

                </div>

                {{-- TOKEN ANTERIOR DAHUA --}}

                @if ($requiresRegeneration)

                    <div
                        class="space-y-3 rounded-lg border
                                border-amber-200 bg-amber-50 p-4
                                dark:border-amber-900
                                dark:bg-amber-950/50">

                        <div class="flex items-start gap-3">

                            <flux:icon.exclamation-triangle
                                class="mt-0.5 size-5 shrink-0
                                       text-amber-600 dark:text-amber-400" />

                            <div class="space-y-1">

                                <div
                                    class="text-sm font-medium
                                            text-amber-800
                                            dark:text-amber-300">

                                    Actualización de webhook requerida

                                </div>

                                <div
                                    class="text-xs text-amber-700
                                            dark:text-amber-400">

                                    Este dispositivo utiliza un token
                                    anterior que no es compatible con
                                    la configuración mediante subdominios.

                                    Regenerá el token para obtener
                                    la nueva dirección del servidor Dahua.

                                </div>

                            </div>

                        </div>

                        <flux:button type="button" size="sm" icon="arrow-path"
                            wire:click="regenerateDeviceWebhook"
                            wire:confirm="La URL anterior dejará de funcionar. ¿Regenerar el token?"
                            wire:loading.attr="disabled">

                            Regenerar token

                        </flux:button>

                    </div>
                @else
                    {{-- CONFIGURACIÓN DEL DISPOSITIVO --}}

                    <flux:separator />

                    <div class="space-y-1">

                        <flux:heading>
                            Configuración en el dispositivo
                        </flux:heading>

                        @if ($isDahua)
                            <flux:text class="text-xs">
                                Ingresá a Red → Centro de alarmas
                                (Alarm Center), habilitá el servicio
                                y completá los siguientes campos.
                            </flux:text>
                        @else
                            <flux:text class="text-xs">
                                Ingresá a la configuración de red avanzada
                                del equipo Hikvision y buscá la opción
                                HTTP Listening o Servidor HTTP.
                            </flux:text>
                        @endif

                    </div>

                    {{-- CAMPOS DE CONFIGURACIÓN --}}

                    @php
                        $configurationFields = [
                            [
                                'key' => 'host',
                                'label' => 'Dirección del servidor',
                                'value' => $webhook['host'],
                                'full_width' => true,
                            ],
                            [
                                'key' => 'protocol',
                                'label' => 'Protocolo',
                                'value' => $webhook['protocol'],
                                'full_width' => false,
                            ],
                            [
                                'key' => 'port',
                                'label' => 'Puerto',
                                'value' => $webhook['port'],
                                'full_width' => false,
                            ],
                        ];

                        if ($isDahua) {
                            $configurationFields[] = [
                                'key' => 'image_upload_path',
                                'label' => 'Ruta de subida de imágenes',
                                'value' => $webhook['image_upload_path'] ?? '',
                                'full_width' => true,
                            ];
                        } else {
                            $configurationFields[] = [
                                'key' => 'path',
                                'label' => 'Ruta / URL del servidor HTTP',
                                'value' => $webhook['path'],
                                'full_width' => true,
                            ];
                        }
                    @endphp

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                        @foreach ($configurationFields as $field)
                            <div wire:key="webhook-field-{{ $field['key'] }}" @class(['space-y-1', 'sm:col-span-2' => $field['full_width']])>

                                <flux:text class="text-xs">

                                    {{ $field['label'] }}

                                </flux:text>

                                <div class="flex items-center gap-2" x-data="{
                                    copied: false,

                                    async copy() {
                                        const input = this.$refs.field;

                                        try {
                                            if (
                                                navigator.clipboard &&
                                                window.isSecureContext
                                            ) {
                                                await navigator.clipboard.writeText(
                                                    input.value
                                                );
                                            } else {
                                                throw new Error('Clipboard unavailable');
                                            }
                                        } catch (error) {
                                            input.focus();
                                            input.select();

                                            input.setSelectionRange(
                                                0,
                                                input.value.length
                                            );

                                            try {
                                                if (!document.execCommand('copy')) {
                                                    throw new Error('Copy failed');
                                                }
                                            } catch (fallbackError) {
                                                alert(
                                                    'Seleccioná el texto y presioná Ctrl+C.'
                                                );

                                                return;
                                            }
                                        }

                                        this.copied = true;

                                        setTimeout(() => {
                                            this.copied = false;
                                        }, 2000);
                                    }
                                }">

                                    <input type="text" readonly x-ref="field" value="{{ $field['value'] }}"
                                        x-on:click="$el.select()"
                                        class="min-w-0 flex-1 rounded-lg border
                                               border-zinc-200 bg-zinc-50 p-2.5
                                               font-mono text-xs
                                               dark:border-zinc-700
                                               dark:bg-zinc-800" />

                                    <flux:button type="button" size="sm" icon="clipboard"
                                        x-on:click.prevent="copy()">

                                        <span x-text="copied ? 'Copiado' : 'Copiar'">
                                        </span>

                                    </flux:button>

                                </div>

                            </div>
                        @endforeach

                    </div>

                    {{-- INFORMACIÓN ESPECÍFICA DAHUA --}}

                    @if ($isDahua)
                        <div
                            class="space-y-2 rounded-lg border
                                    border-zinc-200 bg-zinc-50 p-3
                                    dark:border-zinc-700
                                    dark:bg-zinc-800/50">

                            <div class="flex items-center gap-2">

                                <flux:icon.information-circle class="size-4 shrink-0 text-zinc-500" />

                                <div class="text-xs font-medium">

                                    Notificación automática de eventos

                                </div>

                            </div>

                            <div class="break-all font-mono text-xs">

                                {{ $webhook['notification_path'] ?? '/cgi-bin/NotifyEvent' }}

                            </div>

                            <flux:text class="text-xs">
                                Dahua utiliza esta ruta automáticamente.
                                No es necesario ingresarla en la dirección
                                del servidor ni en la ruta de subida
                                de imágenes.
                            </flux:text>

                        </div>

                        <flux:text class="text-xs">
                            La recepción de imágenes todavía no está
                            implementada. La ruta indicada se reserva
                            para una futura integración.
                        </flux:text>
                    @endif

                    <flux:separator />

                    {{-- URL COMPLETA --}}

                    <div class="space-y-1">

                        <flux:text class="text-xs">

                            {{ $isDahua ? 'URL de recepción de eventos' : 'URL del webhook' }}

                        </flux:text>

                        <div class="flex items-center gap-2" x-data="{
                            copied: false,

                            async copy() {
                                const input = this.$refs.field;

                                try {
                                    if (
                                        navigator.clipboard &&
                                        window.isSecureContext
                                    ) {
                                        await navigator.clipboard.writeText(
                                            input.value
                                        );
                                    } else {
                                        throw new Error('Clipboard unavailable');
                                    }
                                } catch (error) {
                                    input.focus();
                                    input.select();

                                    input.setSelectionRange(
                                        0,
                                        input.value.length
                                    );

                                    try {
                                        if (!document.execCommand('copy')) {
                                            throw new Error('Copy failed');
                                        }
                                    } catch (fallbackError) {
                                        alert(
                                            'Seleccioná el texto y presioná Ctrl+C.'
                                        );

                                        return;
                                    }
                                }

                                this.copied = true;

                                setTimeout(() => {
                                    this.copied = false;
                                }, 2000);
                            }
                        }">

                            <input type="text" readonly x-ref="field" value="{{ $webhook['url'] }}"
                                x-on:click="$el.select()"
                                class="min-w-0 flex-1 rounded-lg border
                                       border-zinc-200 bg-zinc-50 p-2.5
                                       font-mono text-xs
                                       dark:border-zinc-700
                                       dark:bg-zinc-800" />

                            <flux:button type="button" size="sm" icon="clipboard" x-on:click.prevent="copy()">

                                <span x-text="copied ? 'Copiado' : 'Copiar'">
                                </span>

                            </flux:button>

                        </div>

                        <flux:text class="text-xs">
                            Esta dirección contiene un token privado.
                            No la compartas con terceros.
                        </flux:text>

                    </div>

                    {{-- MÉTODO HTTP --}}

                    <div class="flex items-center justify-between gap-3">

                        <flux:text class="text-xs">
                            Método HTTP
                        </flux:text>

                        <span class="font-mono text-xs font-medium">
                            POST
                        </span>

                    </div>

                @endif

                <flux:separator />

                {{-- ESTADÍSTICAS --}}

                <div class="flex items-center justify-between gap-2">

                    <flux:heading>
                        Estado de recepción
                    </flux:heading>

                    <flux:button type="button" size="sm" variant="ghost" icon="arrow-path"
                        wire:click="refreshDeviceWebhook" wire:loading.attr="disabled">

                        Actualizar

                    </flux:button>

                </div>

                <div class="grid grid-cols-3 gap-2">

                    <div class="rounded-lg bg-zinc-50 p-3
                                text-center dark:bg-zinc-800">

                        <div class="text-xl font-semibold">

                            {{ number_format($webhook['received_count'] ?? 0, 0, ',', '.') }}

                        </div>

                        <flux:text class="text-xs">
                            Recibidos
                        </flux:text>

                    </div>

                    <div class="rounded-lg bg-zinc-50 p-3
                                text-center dark:bg-zinc-800">

                        <div
                            class="text-xl font-semibold
                                    text-green-600 dark:text-green-400">

                            {{ number_format($webhook['processed_count'] ?? 0, 0, ',', '.') }}

                        </div>

                        <flux:text class="text-xs">
                            Procesados
                        </flux:text>

                    </div>

                    <div class="rounded-lg bg-zinc-50 p-3
                                text-center dark:bg-zinc-800">

                        <div
                            class="text-xl font-semibold
                                    text-red-600 dark:text-red-400">

                            {{ number_format($webhook['failed_count'] ?? 0, 0, ',', '.') }}

                        </div>

                        <flux:text class="text-xs">
                            Fallidos
                        </flux:text>

                    </div>

                </div>

                {{-- ÚLTIMA RECEPCIÓN --}}

                <div class="space-y-2 text-sm">

                    <div class="flex justify-between gap-3">

                        <flux:text>
                            Estado
                        </flux:text>

                        <span class="text-right font-medium">

                            {{ $webhook['status_label'] }}

                        </span>

                    </div>

                    <div class="flex justify-between gap-3">

                        <flux:text>
                            Última recepción
                        </flux:text>

                        <span class="text-right font-medium">

                            {{ $webhook['last_received_at'] ?? 'Sin recepciones' }}

                        </span>

                    </div>

                    <div class="flex justify-between gap-3">

                        <flux:text>
                            Último procesamiento
                        </flux:text>

                        <span class="text-right font-medium">

                            {{ $webhook['last_success_at'] ?? 'Sin procesar' }}

                        </span>

                    </div>

                    <div class="flex justify-between gap-3">

                        <flux:text>
                            Última IP
                        </flux:text>

                        <span class="break-all text-right font-mono">

                            {{ $webhook['last_ip'] ?? '—' }}

                        </span>

                    </div>

                </div>

                {{-- ÚLTIMO ERROR --}}

                @if (!empty($webhook['last_error']))
                    <div
                        class="rounded-lg bg-red-50 p-3
                                text-xs text-red-700
                                dark:bg-red-950 dark:text-red-300">

                        <div class="mb-1 font-medium">

                            Último error registrado

                        </div>

                        {{ $webhook['last_error'] }}

                    </div>
                @endif

                <flux:separator />

                {{-- ACCIONES --}}

                <div class="flex flex-wrap items-center gap-2">

                    @if ($webhook['is_active'])
                        <flux:button type="button" size="sm" variant="ghost" icon="pause"
                            wire:click="disableDeviceWebhook" wire:confirm="¿Deshabilitar la recepción de eventos?"
                            wire:loading.attr="disabled">

                            Deshabilitar

                        </flux:button>
                    @else
                        <flux:button type="button" size="sm" variant="primary" icon="play"
                            wire:click="enableDeviceWebhook" wire:loading.attr="disabled">

                            Habilitar

                        </flux:button>
                    @endif

                    @if (!$requiresRegeneration)
                        <flux:button type="button" size="sm" variant="ghost" icon="arrow-path"
                            wire:click="regenerateDeviceWebhook"
                            wire:confirm="La URL anterior dejará de funcionar. ¿Regenerar el token?"
                            wire:loading.attr="disabled">

                            Regenerar token

                        </flux:button>
                    @endif

                </div>

            </div>

        @endif

    @endif

</div>
