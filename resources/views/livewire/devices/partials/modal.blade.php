<flux:modal wire:model.self="showModal" class="w-full md:min-w-[650px] md:max-w-[750px]">

    <form wire:submit="save" class="space-y-5">

        {{-- Cabecera --}}
        <div>

            <flux:heading size="lg">
                {{ $deviceId ? 'Editar dispositivo' : 'Agregar dispositivo' }}
            </flux:heading>

            <flux:subheading>
                Configurá los datos del equipo y su conexión.
            </flux:subheading>

        </div>

        <flux:separator />

        {{-- Información general --}}
        <div class="space-y-4">

            <flux:heading>
                Información general
            </flux:heading>

            <flux:input label="Nombre del dispositivo" placeholder="Ej. DVR entrada principal" wire:model="name" />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:select label="Tipo de dispositivo" wire:model.live="type">

                    <flux:select.option value="ip_camera">
                        Cámara IP
                    </flux:select.option>

                    <flux:select.option value="dvr">
                        DVR
                    </flux:select.option>

                    <flux:select.option value="nvr">
                        NVR
                    </flux:select.option>

                </flux:select>

                <flux:select label="Fabricante" wire:model.live="brand">

                    <flux:select.option value="hikvision">
                        Hikvision
                    </flux:select.option>

                    <flux:select.option value="dahua">
                        Dahua
                    </flux:select.option>

                    <flux:select.option value="ezviz">
                        EZVIZ
                    </flux:select.option>

                    <flux:select.option value="generic">
                        Genérico / Otro
                    </flux:select.option>

                </flux:select>

                <flux:input label="Modelo" placeholder="Opcional" wire:model="model" />

                <flux:input type="number" label="Cantidad de canales" min="1" max="256"
                    wire:model="channelsCount" :disabled="$type === 'ip_camera'" />

            </div>

            @if ($connectionType !== 'p2p')
                <flux:input label="Número de serie" placeholder="Opcional" wire:model="serialNumber" />
            @endif

        </div>

        <flux:separator />

        {{-- Configuración de conexión --}}
        <div class="space-y-4">

            <flux:heading>
                Configuración de conexión
            </flux:heading>

            <flux:select label="Tipo de conexión" wire:model.live="connectionType">

                <flux:select.option value="vpn">
                    VPN
                </flux:select.option>

                <flux:select.option value="direct">
                    Conexión directa
                </flux:select.option>

                @if ($brand === 'dahua')
                    <flux:select.option value="p2p">
                        P2P Cloud
                    </flux:select.option>
                @endif

            </flux:select>

            {{-- Conexión P2P --}}
            @if ($connectionType === 'p2p')

                <div class="space-y-4">

                    <div
                        class="flex items-start gap-3 rounded-lg
                                border border-blue-200 bg-blue-50 p-3
                                dark:border-blue-900 dark:bg-blue-950/50">

                        <flux:icon.cloud class="mt-0.5 size-5 shrink-0 text-blue-500" />

                        <div class="space-y-1">

                            <div
                                class="text-sm font-medium
                                        text-blue-700 dark:text-blue-400">

                                Conexión Dahua P2P

                            </div>

                            <div
                                class="text-xs text-blue-600
                                        dark:text-blue-300">

                                Permite conectar el dispositivo mediante
                                su número de serie, sin configurar una
                                dirección IP pública ni abrir puertos
                                en el router.

                            </div>

                        </div>

                    </div>

                    <flux:input label="Número de serie (SN)" placeholder="Ingresá el número de serie del dispositivo"
                        wire:model="serialNumber" autocomplete="off" required />

                    <flux:text class="text-xs">

                        Encontrá el número de serie en la configuración
                        P2P del equipo o en su etiqueta de identificación.
                        El servicio P2P debe estar habilitado y en línea.

                    </flux:text>

                    <div
                        class="rounded-lg border border-zinc-200
                                bg-zinc-50 p-3
                                dark:border-zinc-700 dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.server class="size-4 text-zinc-500" />

                            <span class="text-sm font-medium">
                                Configuración automática
                            </span>

                        </div>

                        <flux:text class="mt-1 text-xs">

                            Atalaya gestionará el túnel P2P y asignará
                            automáticamente el puerto local de conexión.

                        </flux:text>

                    </div>

                </div>
            @else
                {{-- Configuración VPN --}}
                @if ($connectionType === 'vpn')

                    <flux:select label="Gateway" wire:model="gatewayId">

                        <flux:select.option value="">
                            Sin gateway asignado
                        </flux:select.option>

                        @foreach ($gateways as $gateway)
                            <flux:select.option value="{{ $gateway->id }}">

                                {{ $gateway->name }}

                                {{ !$gateway->is_active ? '(Inactivo)' : '' }}

                            </flux:select.option>
                        @endforeach

                    </flux:select>

                    @if ($gateways->isEmpty())
                        <flux:text class="text-xs">

                            Todavía no hay gateways registrados.
                            Podés utilizar una VPN existente.

                        </flux:text>
                    @endif

                @endif

                {{-- Dirección y puertos --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                    <flux:input label="Host / Dirección IP" placeholder="192.168.1.2" wire:model="host" required />

                    <flux:input label="IP local" placeholder="Opcional" wire:model="localIp" />

                    <flux:input type="number" label="Puerto RTSP" min="1" max="65535"
                        wire:model="rtspPort" />

                    <flux:input type="number" label="Puerto HTTP" min="1" max="65535"
                        wire:model="httpPort" />

                </div>

            @endif

        </div>

        <flux:separator />

        {{-- Credenciales --}}
        <div class="space-y-4">

            <flux:heading>
                Credenciales de acceso
            </flux:heading>

            @if ($connectionType === 'p2p')
                <flux:text class="text-xs">

                    Utilizá el usuario y la contraseña del DVR,
                    NVR o cámara, no las credenciales de tu cuenta DMSS.

                </flux:text>
            @endif

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:input label="Usuario" placeholder="admin" autocomplete="off" wire:model="username"
                    :required="$connectionType === 'p2p' && !$deviceId" />

                <flux:input type="password" label="Contraseña" autocomplete="new-password" wire:model="password"
                    :required="$connectionType === 'p2p' && !$deviceId" viewable />

            </div>

            @if ($deviceId)
                <flux:text class="text-xs">

                    Dejá estos campos vacíos para conservar
                    las credenciales actuales.

                </flux:text>
            @endif

        </div>

        <flux:separator />

        {{-- Configuración adicional --}}
        <div class="space-y-4">

            <flux:textarea label="Observaciones" placeholder="Información adicional del dispositivo..." rows="3"
                wire:model="notes" />

            <flux:switch label="Dispositivo activo" wire:model="isActive" />

        </div>

        {{-- Información temporal P2P --}}
        @if ($connectionType === 'p2p')
            <div
                class="flex items-start gap-2 rounded-lg
                        border border-amber-200 bg-amber-50 p-3
                        dark:border-amber-900 dark:bg-amber-950/50">

                <flux:icon.information-circle class="size-5 shrink-0 text-amber-500" />

                <div class="text-xs text-amber-700 dark:text-amber-400">

                    El dispositivo se guardará con su configuración P2P.
                    La conexión y sincronización de cámaras todavía
                    están pendientes de implementación.

                </div>

            </div>
        @endif

        <flux:separator />

        {{-- Botones --}}
        <div class="flex justify-end gap-2">

            <flux:button type="button" variant="ghost" wire:click="closeModal">

                Cancelar

            </flux:button>

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">

                {{ $deviceId ? 'Guardar cambios' : 'Agregar dispositivo' }}

            </flux:button>

        </div>

    </form>

</flux:modal>
