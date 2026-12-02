@php
    $hasRemoteDevices = $devices->contains(function ($device) {
        return $device->usesP2p() || $device->usesAutoRegister();
    });
@endphp

<div class="space-y-3 sm:space-y-6" @if ($hasRemoteDevices) wire:poll.5s.visible="refreshDeviceStatus" @endif>
    {{-- Cabecera --}}
    <div class="flex flex-col gap-3 sm:flex-row
                sm:items-center sm:justify-between">

        <div class="flex items-center gap-3">

            <div
                class="flex size-10 shrink-0 items-center
                        justify-center rounded-xl bg-blue-50
                        text-blue-600 sm:size-14
                        dark:bg-blue-950 dark:text-blue-400">

                <flux:icon.server class="size-5 sm:size-7" />

            </div>

            <div>

                <flux:heading size="xl">
                    Dispositivos
                </flux:heading>

                <flux:subheading>
                    Administración y monitoreo de equipos.
                </flux:subheading>

            </div>

        </div>

        @if (auth()->user()->isSuperAdmin())
            <flux:button variant="primary" icon="plus" :href="route('sites.index')" wire:navigate>

                Agregar dispositivo

            </flux:button>
        @endif

    </div>

    {{-- Mensaje de confirmación --}}
    @if (session()->has('device-success'))
        <div
            class="flex items-center gap-2 rounded-lg
                    border border-green-200 bg-green-50
                    p-3 text-sm text-green-700
                    dark:border-green-900 dark:bg-green-950
                    dark:text-green-400">

            <flux:icon.check-circle class="size-5 shrink-0" />

            {{ session('device-success') }}

        </div>
    @endif

    {{-- Mensaje de error --}}
    @if (session()->has('device-error'))
        <div
            class="flex items-center gap-2 rounded-lg
                    border border-red-200 bg-red-50
                    p-3 text-sm text-red-700
                    dark:border-red-900 dark:bg-red-950
                    dark:text-red-400">

            <flux:icon.exclamation-circle class="size-5 shrink-0" />

            {{ session('device-error') }}

        </div>
    @endif

    @error('p2p')
        <div
            class="rounded-lg border border-red-200
                    bg-red-50 p-3 text-sm text-red-700
                    dark:border-red-900 dark:bg-red-950
                    dark:text-red-400">

            {{ $message }}

        </div>
    @enderror

    {{-- Estadísticas --}}

    <div class="grid grid-cols-2 gap-2
            sm:grid-cols-3 sm:gap-3 lg:grid-cols-4 xl:grid-cols-7">

        @foreach ([['Dispositivos', $statistics['total'], 'server', 'text-blue-500'], ['En línea', $statistics['online'], 'check-circle', 'text-green-500'], ['Con problemas', $statistics['offline'], 'exclamation-circle', 'text-red-500'], ['Sin comprobar', $statistics['unknown'], 'question-mark-circle', 'text-zinc-400'], ['Inactivos', $statistics['inactive'], 'minus-circle', 'text-zinc-400'], ['P2P conectados', $statistics['p2p_connected'] . '/' . $statistics['p2p_total'], 'signal', 'text-blue-500'], ['Registro activo', $statistics['auto_register_connected'] . '/' . $statistics['auto_register_total'], 'signal', 'text-blue-500']] as [$label, $count, $icon, $color])
            {{-- Listado --}}
            <div
                class="rounded-xl border border-zinc-200
                bg-white p-3 sm:p-5
                dark:border-zinc-700 dark:bg-zinc-900">

                {{-- Buscador y filtros --}}
                <div x-data="{ filtersOpen: false }" class="mb-4 space-y-3">

                    <div class="flex items-center gap-2">

                        <div class="min-w-0 flex-1">

                            <flux:input icon="magnifying-glass" placeholder="Buscar dispositivos..."
                                wire:model.live.debounce.300ms="search" clearable />

                        </div>

                        <flux:button variant="outline" icon="funnel" x-on:click="filtersOpen = !filtersOpen">

                            Filtros

                        </flux:button>

                        <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh"
                            title="Actualizar listado" />

                    </div>

                    {{-- Filtros desplegables --}}
                    <div x-show="filtersOpen" x-collapse x-cloak>

                        <div class="grid grid-cols-2 gap-2 lg:grid-cols-5">

                            {{-- Instalación --}}
                            <flux:select wire:model.live="filterSite">

                                <flux:select.option value="">
                                    Instalaciones
                                </flux:select.option>

                                @foreach ($sites as $site)
                                    <flux:select.option value="{{ $site->id }}">
                                        {{ $site->name }}
                                    </flux:select.option>
                                @endforeach

                            </flux:select>

                            {{-- Tipo --}}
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

                            {{-- Fabricante --}}
                            <flux:select wire:model.live="filterBrand">

                                <flux:select.option value="">
                                    Fabricantes
                                </flux:select.option>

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
                                    Genérico
                                </flux:select.option>

                            </flux:select>

                            {{-- Tipo de conexión --}}

                            <flux:select wire:model.live="filterConnection">

                                <flux:select.option value="">
                                    Todas las conexiones
                                </flux:select.option>

                                <flux:select.option value="direct">
                                    Directa
                                </flux:select.option>

                                <flux:select.option value="vpn">
                                    VPN
                                </flux:select.option>

                                <flux:select.option value="p2p">
                                    P2P Cloud
                                </flux:select.option>

                                <flux:select.option value="auto_register">
                                    Registro activo
                                </flux:select.option>

                            </flux:select>

                            {{-- Estado --}}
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

                                <flux:select.option value="inactive">
                                    Inactivo
                                </flux:select.option>

                                <flux:select.option value="p2p_connected">
                                    P2P conectado
                                </flux:select.option>

                                <flux:select.option value="p2p_disconnected">
                                    P2P desconectado
                                </flux:select.option>

                                <flux:select.option value="p2p_connecting">
                                    P2P conectando
                                </flux:select.option>

                                <flux:select.option value="p2p_error">
                                    Error P2P
                                </flux:select.option>

                            </flux:select>

                        </div>

                    </div>

                    @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus || $filterConnection)
                        <div class="flex justify-end">

                            <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="clearFilters">

                                Limpiar filtros

                            </flux:button>

                        </div>
                    @endif

                </div>

                <flux:separator class="mb-3" />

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
                                        Instalación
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

                            <tbody
                                class="divide-y divide-zinc-200
                                  dark:divide-zinc-700">

                                @foreach ($devices as $device)
                                    <tr wire:key="global-device-{{ $device->id }}"
                                        class="transition-colors hover:bg-zinc-50
                                       dark:hover:bg-zinc-800/50">

                                        {{-- Dispositivo --}}
                                        <td class="px-3 py-3">

                                            <div class="flex items-center gap-3">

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

                                                <div>

                                                    <div class="font-medium">
                                                        {{ $device->name }}
                                                    </div>

                                                    <div class="text-xs text-zinc-500">

                                                        {{ $device->type_label }}
                                                        · {{ $device->brand_label }}

                                                    </div>

                                                    @if ($device->model)
                                                        <div class="text-xs text-zinc-500">
                                                            {{ $device->model }}
                                                        </div>
                                                    @endif

                                                </div>

                                            </div>

                                        </td>

                                        {{-- Instalación --}}
                                        <td class="px-3 py-3">

                                            @if ($device->site)
                                                <a href="{{ route('sites.show', $device->site) }}" wire:navigate
                                                    class="font-medium hover:text-blue-500">

                                                    {{ $device->site->name }}

                                                </a>
                                            @else
                                                <span class="text-zinc-400">
                                                    Sin instalación
                                                </span>
                                            @endif

                                        </td>

                                        {{-- Conexión --}}
                                        <td class="px-3 py-3">

                                            @include('livewire.devices.partials.connection', [
                                                'device' => $device,
                                            ])

                                        </td>

                                        {{-- Canales --}}
                                        <td class="px-3 py-3">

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
                                        <td class="px-3 py-3">

                                            @include('livewire.devices.partials.status', [
                                                'device' => $device,
                                            ])

                                        </td>

                                        {{-- Acciones --}}
                                        <td class="px-3 py-3 text-right">

                                            <div
                                                class="flex flex-wrap items-center
                                                justify-end gap-1">

                                                @include('livewire.devices.partials.actions', [
                                                    'device' => $device,
                                                ])

                                                @if ($device->site)
                                                    <flux:button variant="ghost" size="sm" icon="arrow-right"
                                                        :href="route('sites.show', $device->site)" wire:navigate
                                                        title="Ver instalación" />
                                                @endif

                                            </div>

                                        </td>

                                    </tr>
                                @endforeach

                            </tbody>

                        </table>

                    </div>

                    {{-- Listado móvil --}}
                    <div class="space-y-2 md:hidden">

                        @foreach ($devices as $device)
                            <div wire:key="global-device-mobile-{{ $device->id }}"
                                class="rounded-lg border border-zinc-200
                               p-2.5 dark:border-zinc-700">

                                <div class="flex items-start gap-2.5">

                                    {{-- Icono --}}
                                    <div
                                        class="flex size-9 shrink-0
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

                                    {{-- Información --}}
                                    <div class="min-w-0 flex-1">

                                        <div
                                            class="flex items-start
                                            justify-between gap-2">

                                            <div class="min-w-0">

                                                <div class="truncate text-sm font-medium">

                                                    {{ $device->name }}

                                                </div>

                                                <div class="truncate text-xs text-zinc-500">

                                                    {{ $device->site?->name ?? 'Sin instalación' }}
                                                    · {{ $device->brand_label }}

                                                </div>

                                                @if ($device->model)
                                                    <div class="truncate text-xs text-zinc-500">
                                                        {{ $device->model }}
                                                    </div>
                                                @endif

                                            </div>

                                            <div class="max-w-[50%] text-right">

                                                @include('livewire.devices.partials.status', [
                                                    'device' => $device,
                                                ])

                                            </div>

                                        </div>

                                        {{-- Conexión --}}
                                        <div class="mt-2 break-words text-xs">

                                            @include('livewire.devices.partials.connection', [
                                                'device' => $device,
                                            ])

                                        </div>

                                        {{-- Canales --}}
                                        <div class="mt-1 text-xs text-zinc-500">

                                            {{ $device->cameras_count }}
                                            /
                                            {{ $device->channels_count }}
                                            canales configurados

                                        </div>

                                    </div>

                                </div>

                                {{-- Acciones móvil --}}
                                <div
                                    class="mt-2 flex flex-wrap items-center
                                    justify-end gap-1 border-t
                                    border-zinc-100 pt-2
                                    dark:border-zinc-800">

                                    @include('livewire.devices.partials.actions', ['device' => $device])

                                    @if ($device->site)
                                        <flux:button variant="ghost" size="sm" icon="chevron-right"
                                            :href="route('sites.show', $device->site)" wire:navigate
                                            title="Ver instalación" />
                                    @endif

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
                    <div
                        class="flex flex-col items-center
                        justify-center gap-3 py-12 text-center">

                        <div class="rounded-xl bg-zinc-100 p-4
                            dark:bg-zinc-800">

                            <flux:icon.server class="size-8 text-zinc-400" />

                        </div>

                        <flux:heading>
                            No hay dispositivos
                        </flux:heading>

                        <flux:text>

                            @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus || $filterConnection)
                                No se encontraron equipos con estos filtros.
                            @else
                                Todavía no hay dispositivos registrados.
                            @endif

                        </flux:text>

                        @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus || $filterConnection)
                            <flux:button variant="ghost" size="sm" wire:click="clearFilters">

                                Limpiar filtros

                            </flux:button>
                        @elseif (auth()->user()->isSuperAdmin())
                            <flux:button variant="primary" size="sm" icon="plus" :href="route('sites.index')"
                                wire:navigate>

                                Agregar dispositivo

                            </flux:button>
                        @endif

                    </div>

                @endif

            </div>

            {{-- Formulario reutilizable de dispositivos --}}
            @livewire('devices.form', [], key('global-device-form'))

    </div>
