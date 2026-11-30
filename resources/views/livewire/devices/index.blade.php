<div class="space-y-3 sm:space-y-6">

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

    {{-- Estadísticas --}}
    <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-5">

        @foreach ([['Dispositivos', $statistics['total'], 'server', 'text-blue-500'], ['En línea', $statistics['online'], 'check-circle', 'text-green-500'], ['Con problemas', $statistics['offline'], 'exclamation-circle', 'text-red-500'], ['Sin comprobar', $statistics['unknown'], 'question-mark-circle', 'text-zinc-400'], ['Inactivos', $statistics['inactive'], 'minus-circle', 'text-zinc-400']] as [$label, $count, $icon, $color])
            <div
                class="rounded-lg border border-zinc-200
                        bg-white p-2.5 sm:rounded-xl sm:p-4
                        dark:border-zinc-700 dark:bg-zinc-900">

                <div class="flex items-center justify-between
                            gap-2 sm:block">

                    <div class="flex min-w-0 items-center
                                gap-2 sm:justify-between">

                        <flux:icon :name="$icon"
                            class="size-4 shrink-0 sm:order-last
                                   sm:size-5 {{ $color }}" />

                        <span
                            class="truncate text-xs text-zinc-500
                                     sm:text-sm dark:text-zinc-400">

                            {{ $label }}

                        </span>

                    </div>

                    <div class="text-lg font-semibold leading-none
                                sm:mt-3 sm:text-3xl">

                        {{ $count }}

                    </div>

                </div>

            </div>
        @endforeach

    </div>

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

                <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" title="Actualizar listado" />

            </div>

            {{-- Filtros desplegables --}}
            <div x-show="filtersOpen" x-collapse x-cloak>

                <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">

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

                    </flux:select>

                </div>

            </div>

            @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus)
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

                    <tbody class="divide-y divide-zinc-200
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

                                    <div class="font-medium">
                                        {{ $device->host }}
                                    </div>

                                    <div class="text-xs text-zinc-500">

                                        {{ $device->connection_type_label }}
                                        · RTSP {{ $device->rtsp_port }}

                                    </div>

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

                                </td>

                                {{-- Acciones --}}
                                <td class="px-3 py-3 text-right">

                                    <div class="flex items-center justify-end gap-1">

                                        {{-- Editar dispositivo --}}
                                        @can('update', $device)
                                            <flux:button variant="ghost" size="sm" icon="pencil-square"
                                                wire:click="$dispatch('edit-device', { deviceId: {{ $device->id }} })">

                                                Editar

                                            </flux:button>
                                        @endcan

                                        {{-- Ver instalación --}}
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

                                <div class="flex flex-wrap items-center gap-1.5">

                                    <span class="truncate text-sm font-medium">
                                        {{ $device->name }}
                                    </span>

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

                                <div class="mt-0.5 truncate text-xs text-zinc-500">

                                    {{ $device->site?->name ?? 'Sin instalación' }}
                                    · {{ $device->brand_label }}

                                </div>

                                <div class="mt-1 truncate text-xs text-zinc-500">

                                    {{ $device->host }}
                                    · {{ $device->connection_type_label }}

                                </div>

                                <div class="mt-1 text-xs text-zinc-500">

                                    {{ $device->cameras_count }}
                                    /
                                    {{ $device->channels_count }}
                                    canales

                                </div>

                            </div>

                            {{-- Acciones móvil --}}
                            <div class="flex shrink-0 items-center gap-1">

                                @can('update', $device)
                                    <flux:button variant="ghost" size="sm" icon="pencil-square"
                                        wire:click="$dispatch('edit-device', { deviceId: {{ $device->id }} })"
                                        title="Editar dispositivo" />
                                @endcan

                                @if ($device->site)
                                    <flux:button variant="ghost" size="sm" icon="chevron-right"
                                        :href="route('sites.show', $device->site)" wire:navigate
                                        title="Ver instalación" />
                                @endif

                            </div>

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
                        justify-center gap-3 py-12 text-center">

                <div class="rounded-xl bg-zinc-100 p-4
                            dark:bg-zinc-800">

                    <flux:icon.server class="size-8 text-zinc-400" />

                </div>

                <flux:heading>
                    No hay dispositivos
                </flux:heading>

                <flux:text>

                    @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus)
                        No se encontraron equipos con estos filtros.
                    @else
                        Todavía no hay dispositivos registrados.
                    @endif

                </flux:text>

                @if ($search || $filterSite || $filterType || $filterBrand || $filterStatus)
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
