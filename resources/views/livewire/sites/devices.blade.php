<div class="space-y-4">

    <div
        class="rounded-xl border border-zinc-200
                bg-white p-4 sm:p-5
                dark:border-zinc-700 dark:bg-zinc-900">

        {{-- Cabecera --}}
        <div class="flex flex-col gap-4 sm:flex-row
                    sm:items-center sm:justify-between">

            <div>

                <flux:heading size="lg">
                    Dispositivos
                </flux:heading>

                <flux:subheading>
                    DVR, NVR y cámaras IP de esta instalación.
                </flux:subheading>

            </div>

            @can('create', [\App\Models\Device::class, $site])
                <flux:button variant="primary" icon="plus" wire:click="create">

                    Agregar dispositivo

                </flux:button>
            @endcan

        </div>

        <flux:separator class="my-4" />

        {{-- Mensaje de éxito --}}
        @if (session()->has('device-success'))
            <div
                class="mb-4 flex items-center gap-2
                        rounded-lg bg-green-50 p-3 text-sm
                        text-green-700 dark:bg-green-950
                        dark:text-green-300">

                <flux:icon.check-circle class="size-5 shrink-0" />

                {{ session('device-success') }}

            </div>
        @endif

        {{-- Filtros --}}
        <div class="mb-4 grid grid-cols-1 gap-3
                    sm:grid-cols-2 lg:grid-cols-4">

            <div class="sm:col-span-2">

                <flux:input icon="magnifying-glass" placeholder="Buscar dispositivos..."
                    wire:model.live.debounce.300ms="search" clearable />

            </div>

            <flux:select wire:model.live="filterType">

                <flux:select.option value="">
                    Todos los tipos
                </flux:select.option>

                <flux:select.option value="dvr">
                    DVR
                </flux:select.option>

                <flux:select.option value="nvr">
                    NVR
                </flux:select.option>

                <flux:select.option value="ip_camera">
                    Cámara IP
                </flux:select.option>

            </flux:select>

            <flux:select wire:model.live="filterStatus">

                <flux:select.option value="">
                    Todos los estados
                </flux:select.option>

                <flux:select.option value="online">
                    En línea
                </flux:select.option>

                <flux:select.option value="offline">
                    Desconectado
                </flux:select.option>

                <flux:select.option value="unknown">
                    Sin comprobar
                </flux:select.option>

                <flux:select.option value="error">
                    Error
                </flux:select.option>

            </flux:select>

        </div>

        @if ($devices->isNotEmpty())

            {{-- Tabla escritorio --}}
            <div class="hidden overflow-x-auto md:block">

                <table class="w-full text-left text-sm">

                    <thead
                        class="border-b border-zinc-200
                                  text-zinc-500 dark:border-zinc-700
                                  dark:text-zinc-400">

                        <tr>

                            <th class="px-3 py-3 font-medium">
                                Dispositivo
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Conexión
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Canales
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Estado
                            </th>

                            <th class="px-3 py-3 text-right font-medium">
                                Acciones
                            </th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-zinc-200
                                  dark:divide-zinc-700">

                        @foreach ($devices as $device)
                            <tr wire:key="device-row-{{ $device->id }}"
                                class="hover:bg-zinc-50
                                       dark:hover:bg-zinc-800/50">

                                {{-- Dispositivo --}}
                                <td class="px-3 py-4">

                                    <div class="flex items-center gap-3">

                                        <div
                                            class="flex size-10 shrink-0
                                                    items-center justify-center
                                                    rounded-lg bg-blue-50
                                                    text-blue-600
                                                    dark:bg-blue-950
                                                    dark:text-blue-400">

                                            @if ($device->isIpCamera())
                                                <flux:icon.video-camera class="size-5" />
                                            @else
                                                <flux:icon.server class="size-5" />
                                            @endif

                                        </div>

                                        <div>

                                            <div class="font-medium">
                                                {{ $device->name }}
                                            </div>

                                            <div class="text-xs text-zinc-500">

                                                {{ $device->type_label }}
                                                ·
                                                {{ $device->brand_label }}

                                                @if ($device->model)
                                                    · {{ $device->model }}
                                                @endif

                                            </div>

                                        </div>

                                    </div>

                                </td>

                                {{-- Conexión --}}
                                <td class="px-3 py-4">

                                    <div class="font-medium">
                                        {{ $device->host }}
                                    </div>

                                    <div class="text-xs text-zinc-500">

                                        {{ $device->connection_type_label }}

                                        · RTSP {{ $device->rtsp_port }}

                                    </div>

                                </td>

                                {{-- Canales --}}
                                <td class="px-3 py-4">

                                    <div class="font-medium">

                                        {{ $device->cameras_count }}
                                        /
                                        {{ $device->channels_count }}

                                    </div>

                                    <div class="text-xs text-zinc-500">
                                        Configurados
                                    </div>

                                </td>

                                {{-- Estado --}}
                                <td class="px-3 py-4">

                                    @if (!$device->is_active)
                                        <flux:badge color="zinc" size="sm">
                                            Inactivo
                                        </flux:badge>
                                    @else
                                        <flux:badge size="sm"
                                            :color="match ($device->status) {
                                                                                            'online' => 'green',
                                                                                            'offline' => 'red',
                                                                                            'error' => 'amber',
                                                                                            default => 'zinc',
                                                                                        }">

                                            {{ $device->status_label }}

                                        </flux:badge>
                                    @endif

                                </td>

                                {{-- Acciones --}}
                                <td class="px-3 py-4 text-right">

                                    @can('update', $device)
                                        <flux:button variant="ghost" size="sm" icon="pencil-square"
                                            wire:click="edit({{ $device->id }})">

                                            Editar

                                        </flux:button>
                                    @endcan

                                </td>

                            </tr>
                        @endforeach

                    </tbody>

                </table>

            </div>

            {{-- Tarjetas móviles --}}
            <div class="space-y-3 md:hidden">

                @foreach ($devices as $device)
                    <div wire:key="device-mobile-{{ $device->id }}"
                        class="rounded-lg border border-zinc-200 p-3
                               dark:border-zinc-700">

                        <div class="flex items-start gap-3">

                            <div
                                class="flex size-10 shrink-0
                                        items-center justify-center
                                        rounded-lg bg-blue-50
                                        text-blue-600 dark:bg-blue-950
                                        dark:text-blue-400">

                                @if ($device->isIpCamera())
                                    <flux:icon.video-camera class="size-5" />
                                @else
                                    <flux:icon.server class="size-5" />
                                @endif

                            </div>

                            <div class="min-w-0 flex-1">

                                <div class="truncate font-medium">
                                    {{ $device->name }}
                                </div>

                                <div class="text-xs text-zinc-500">

                                    {{ $device->type_label }}
                                    ·
                                    {{ $device->brand_label }}

                                </div>

                            </div>

                            <flux:badge size="sm"
                                :color="!$device->is_active
                                                                    ? 'zinc'
                                                                    : match ($device->status) {
                                                                        'online' => 'green',
                                                                        'offline' => 'red',
                                                                        'error' => 'amber',
                                                                        default => 'zinc',
                                                                    }">

                                {{ $device->is_active ? $device->status_label : 'Inactivo' }}

                            </flux:badge>

                        </div>

                        <div class="mt-3 flex items-center
                                    justify-between gap-2">

                            <div class="min-w-0 text-xs text-zinc-500">

                                <div class="truncate">

                                    {{ $device->host }}
                                    · {{ $device->connection_type_label }}

                                </div>

                                <div class="mt-1">

                                    {{ $device->cameras_count }}
                                    /
                                    {{ $device->channels_count }}
                                    canales configurados

                                </div>

                            </div>

                            @can('update', $device)
                                <flux:button variant="ghost" size="sm" icon="pencil-square"
                                    wire:click="edit({{ $device->id }})">

                                    Editar

                                </flux:button>
                            @endcan

                        </div>

                    </div>
                @endforeach

            </div>

            {{-- Paginación --}}
            @if ($devices->hasPages())
                <div class="mt-4">
                    {{ $devices->links() }}
                </div>
            @endif
        @else
            {{-- Estado vacío --}}
            <div class="flex flex-col items-center
                        justify-center gap-3 py-10 text-center">

                <div class="rounded-xl bg-zinc-100 p-4
                            dark:bg-zinc-800">

                    <flux:icon.server class="size-8 text-zinc-400" />

                </div>

                <flux:heading>
                    No hay dispositivos
                </flux:heading>

                <flux:text>

                    @if ($search || $filterType || $filterStatus)
                        No se encontraron dispositivos con estos filtros.
                    @else
                        Agregá un DVR, NVR o cámara IP
                        para comenzar a configurar esta instalación.
                    @endif

                </flux:text>

                @if (!$search && !$filterType && !$filterStatus)
                    @can('create', [\App\Models\Device::class, $site])
                        <flux:button variant="primary" icon="plus" size="sm" wire:click="create">

                            Agregar dispositivo

                        </flux:button>
                    @endcan
                @endif

            </div>

        @endif

    </div>

    {{-- Modal --}}
    @can('create', [\App\Models\Device::class, $site])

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

                    <flux:input label="Nombre del dispositivo" placeholder="Ej. Hikvision entrada principal"
                        wire:model="name" />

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

                        <flux:input type="number" label="Puerto RTSP" min="1" max="65535"
                            wire:model="rtspPort" />

                        <flux:input type="number" label="Puerto HTTP" min="1" max="65535"
                            wire:model="httpPort" />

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

                    <flux:textarea label="Observaciones" placeholder="Información adicional del dispositivo..."
                        rows="3" wire:model="notes" />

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

    @endcan

</div>
