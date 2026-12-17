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
                            Generá una URL única para recibir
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
                            Webhook del dispositivo
                        </flux:heading>

                    </div>

                    <flux:badge size="sm" :color="$webhook['is_enabled'] ? 'green' : 'zinc'">

                        {{ $webhook['is_enabled'] ? 'Habilitado' : 'Deshabilitado' }}

                    </flux:badge>

                </div>

                {{-- URL COMPLETA --}}

                <div class="space-y-1">

                    <flux:text class="text-xs">
                        URL del webhook
                    </flux:text>

                    <div class="flex items-center gap-2" x-data="{
                        copied: false,
                    
                        async copy() {
                            const input = this.$refs.field;
                    
                            try {
                                if (navigator.clipboard && window.isSecureContext) {
                                    await navigator.clipboard.writeText(input.value);
                                } else {
                                    throw new Error('Clipboard unavailable');
                                }
                            } catch (error) {
                                input.focus();
                                input.select();
                                input.setSelectionRange(0, input.value.length);
                    
                                try {
                                    if (!document.execCommand('copy')) {
                                        throw new Error('Copy failed');
                                    }
                                } catch (fallbackError) {
                                    alert('Seleccioná el texto y presioná Ctrl+C.');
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

                            <span x-text="copied ? 'Copiado' : 'Copiar'"></span>

                        </flux:button>

                    </div>

                    <flux:text class="text-xs">
                        Esta URL contiene un token privado.
                        No la compartas con terceros.
                    </flux:text>

                </div>

                <flux:separator />

                {{-- CONFIGURACIÓN DEL EQUIPO --}}

                <flux:heading>
                    Configuración en el dispositivo
                </flux:heading>

                @if ($brand === 'hikvision')
                    <flux:text class="text-xs">
                        Ingresá a la configuración de red avanzada
                        del equipo Hikvision y buscá la opción
                        HTTP Listening o Servidor HTTP.
                    </flux:text>
                @elseif ($brand === 'dahua')
                    <flux:text class="text-xs">
                        Ingresá a la configuración de red del
                        dispositivo Dahua y buscá la opción
                        Centro de alarmas (Alarm Center).

                        Si el equipo admite el protocolo HTTP o HTTPS,
                        habilitalo y utilizá los siguientes datos.
                    </flux:text>
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">

                    {{-- SERVIDOR --}}

                    <div class="space-y-1">

                        <flux:text class="text-xs">
                            Dirección del servidor
                        </flux:text>

                        <div
                            class="break-all rounded-lg border
                                    border-zinc-200 bg-zinc-50 p-3
                                    font-mono text-sm
                                    dark:border-zinc-700
                                    dark:bg-zinc-800">

                            {{ $webhook['host'] }}

                        </div>

                    </div>

                    {{-- PROTOCOLO --}}

                    <div class="space-y-1">

                        <flux:text class="text-xs">
                            Protocolo
                        </flux:text>

                        <div
                            class="rounded-lg border
                                    border-zinc-200 bg-zinc-50 p-3
                                    font-mono text-sm
                                    dark:border-zinc-700
                                    dark:bg-zinc-800">

                            {{ $webhook['protocol'] }}

                        </div>

                    </div>

                    {{-- PUERTO --}}

                    <div class="space-y-1">

                        <flux:text class="text-xs">
                            Puerto
                        </flux:text>

                        <div
                            class="rounded-lg border
                                    border-zinc-200 bg-zinc-50 p-3
                                    font-mono text-sm
                                    dark:border-zinc-700
                                    dark:bg-zinc-800">

                            {{ $webhook['port'] }}

                        </div>

                    </div>

                    {{-- MÉTODO --}}

                    <div class="space-y-1">

                        <flux:text class="text-xs">
                            Método HTTP
                        </flux:text>

                        <div
                            class="rounded-lg border
                                    border-zinc-200 bg-zinc-50 p-3
                                    font-mono text-sm
                                    dark:border-zinc-700
                                    dark:bg-zinc-800">

                            POST

                        </div>

                    </div>

                </div>

                {{-- RUTA --}}

                <div class="space-y-1">

                    <flux:text class="text-xs">

                        @if ($brand === 'dahua')
                            Ruta de subida de imágenes
                        @else
                            Ruta / URL del servidor HTTP
                        @endif

                    </flux:text>

                    <div class="flex items-center gap-2" x-data="{
                        copied: false,
                    
                        async copy() {
                            const input = this.$refs.field;
                    
                            try {
                                if (navigator.clipboard && window.isSecureContext) {
                                    await navigator.clipboard.writeText(input.value);
                                } else {
                                    throw new Error('Clipboard unavailable');
                                }
                            } catch (error) {
                                input.focus();
                                input.select();
                                input.setSelectionRange(0, input.value.length);
                    
                                try {
                                    if (!document.execCommand('copy')) {
                                        throw new Error('Copy failed');
                                    }
                                } catch (fallbackError) {
                                    alert('Seleccioná el texto y presioná Ctrl+C.');
                                    return;
                                }
                            }
                    
                            this.copied = true;
                    
                            setTimeout(() => {
                                this.copied = false;
                            }, 2000);
                        }
                    }">

                        <input type="text" readonly x-ref="field" value="{{ $webhook['path'] }}"
                            x-on:click="$el.select()"
                            class="min-w-0 flex-1 rounded-lg border
                                   border-zinc-200 bg-zinc-50 p-2.5
                                   font-mono text-xs
                                   dark:border-zinc-700
                                   dark:bg-zinc-800" />

                        <flux:button type="button" size="sm" icon="clipboard" x-on:click.prevent="copy()">

                            <span x-text="copied ? 'Copiado' : 'Copiar'"></span>

                        </flux:button>

                    </div>

                </div>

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

                            {{ number_format($webhook['received_count'], 0, ',', '.') }}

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

                            {{ number_format($webhook['processed_count'], 0, ',', '.') }}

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

                            {{ number_format($webhook['failed_count'], 0, ',', '.') }}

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

                        <span class="text-right font-mono">

                            {{ $webhook['last_ip'] ?? '—' }}

                        </span>

                    </div>

                </div>

                @if ($webhook['last_error'])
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

                    <flux:button type="button" size="sm" variant="ghost" icon="arrow-path"
                        wire:click="regenerateDeviceWebhook"
                        wire:confirm="La URL anterior dejará de funcionar. ¿Regenerar el token?"
                        wire:loading.attr="disabled">

                        Regenerar token

                    </flux:button>

                </div>

            </div>

        @endif

    @endif

</div>
