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

            <flux:input label="Nombre del dispositivo" placeholder="Ej. Hikvision entrada principal" wire:model="name" />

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

                <flux:select label="Fabricante" wire:model="brand">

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

        </div>

        <flux:separator />

        {{-- Conectividad --}}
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

            </flux:select>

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

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:input label="Host / Dirección IP" placeholder="192.168.1.2" wire:model="host" />

                <flux:input label="IP local" placeholder="Opcional" wire:model="localIp" />

                <flux:input type="number" label="Puerto RTSP" min="1" max="65535" wire:model="rtspPort" />

                <flux:input type="number" label="Puerto HTTP" min="1" max="65535" wire:model="httpPort" />

            </div>

        </div>

        <flux:separator />

        {{-- Credenciales --}}
        <div class="space-y-4">

            <flux:heading>
                Credenciales de acceso
            </flux:heading>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:input label="Usuario" placeholder="admin" autocomplete="off" wire:model="username" />

                <flux:input type="password" label="Contraseña" autocomplete="new-password" wire:model="password"
                    viewable />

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
