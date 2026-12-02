<div class="space-y-4">

    <div
        class="rounded-xl border border-zinc-200
                bg-white p-4 sm:p-5
                dark:border-zinc-700 dark:bg-zinc-900">

        {{-- CABECERA --}}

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

        {{-- MENSAJE DE ÉXITO --}}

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

        {{-- MENSAJE DE ERROR --}}

        @if (session()->has('device-error'))
            <div
                class="mb-4 flex items-center gap-2
                        rounded-lg bg-red-50 p-3 text-sm
                        text-red-700 dark:bg-red-950
                        dark:text-red-300">

                <flux:icon.exclamation-circle class="size-5 shrink-0" />

                {{ session('device-error') }}

            </div>
        @endif

        @error('p2p')
            <div
                class="mb-4 rounded-lg bg-red-50 p-3
                        text-sm text-red-700
                        dark:bg-red-950 dark:text-red-300">

                {{ $message }}

            </div>
        @enderror

        {{-- FILTROS --}}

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

        {{-- VERIFICAR DISPOSITIVOS REMOTOS --}}

        @php
            $hasRemoteDevices = $devices->contains(function ($device) {
                return $device->usesP2p() || $device->usesAutoRegister();
            });
        @endphp

        {{-- LISTADO DE DISPOSITIVOS --}}

        <div @if (!$showModal && !$showDeleteModal && $hasRemoteDevices) wire:poll.5s.visible="refreshDeviceStatus" @endif>

            @if ($devices->isNotEmpty())

                {{-- TABLA ESCRITORIO --}}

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

                        <tbody
                            class="divide-y divide-zinc-200
                                      dark:divide-zinc-700">

                            @foreach ($devices as $device)
                                <tr wire:key="device-row-{{ $device->id }}"
                                    class="hover:bg-zinc-50
                                           dark:hover:bg-zinc-800/50">

                                    {{-- DISPOSITIVO --}}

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
                                                    · {{ $device->brand_label }}

                                                    @if ($device->model)
                                                        · {{ $device->model }}
                                                    @endif

                                                </div>

                                            </div>

                                        </div>

                                    </td>

                                    {{-- CONEXIÓN --}}

                                    <td class="px-3 py-4">

                                        @include('livewire.devices.partials.connection', [
                                            'device' => $device,
                                        ])

                                    </td>

                                    {{-- CANALES --}}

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

                                    {{-- ESTADO --}}

                                    <td class="px-3 py-4">

                                        @include('livewire.devices.partials.status', [
                                            'device' => $device,
                                        ])

                                    </td>

                                    {{-- ACCIONES COMPARTIDAS --}}

                                    <td class="px-3 py-4">

                                        <div class="flex justify-end">

                                            @include('livewire.devices.partials.actions', [
                                                'device' => $device,
                                                'allowDelete' => true,
                                            ])

                                        </div>

                                    </td>

                                </tr>
                            @endforeach

                        </tbody>

                    </table>

                </div>

                {{-- TARJETAS MÓVILES --}}

                <div class="space-y-3 md:hidden">

                    @foreach ($devices as $device)
                        <div wire:key="device-mobile-{{ $device->id }}"
                            class="rounded-lg border border-zinc-200
                                   p-3 dark:border-zinc-700">

                            {{-- CABECERA --}}

                            <div class="flex items-start gap-3">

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

                                <div class="min-w-0 flex-1">

                                    <div class="truncate font-medium">
                                        {{ $device->name }}
                                    </div>

                                    <div class="text-xs text-zinc-500">

                                        {{ $device->type_label }}
                                        · {{ $device->brand_label }}

                                        @if ($device->model)
                                            · {{ $device->model }}
                                        @endif

                                    </div>

                                </div>

                            </div>

                            {{-- INFORMACIÓN --}}

                            <div class="mt-3 grid grid-cols-2 gap-3">

                                <div class="min-w-0 break-words text-sm">

                                    @include('livewire.devices.partials.connection', [
                                        'device' => $device,
                                    ])

                                    <div class="mt-1 text-xs text-zinc-500">

                                        {{ $device->cameras_count }}
                                        /
                                        {{ $device->channels_count }}
                                        canales configurados

                                    </div>

                                </div>

                                <div class="min-w-0 text-right">

                                    @include('livewire.devices.partials.status', [
                                        'device' => $device,
                                    ])

                                </div>

                            </div>

                            {{-- ACCIONES COMPARTIDAS --}}

                            @if (auth()->user()->can('update', $device) || auth()->user()->can('delete', $device))
                                <div
                                    class="mt-3 flex justify-end
                                            border-t border-zinc-100
                                            pt-2 dark:border-zinc-800">

                                    @include('livewire.devices.partials.actions', [
                                        'device' => $device,
                                        'allowDelete' => true,
                                    ])

                                </div>
                            @endif

                        </div>
                    @endforeach

                </div>

                {{-- PAGINACIÓN --}}

                @if ($devices->hasPages())
                    <div class="mt-4">

                        {{ $devices->links() }}

                    </div>
                @endif
            @else
                {{-- ESTADO VACÍO --}}

                <div
                    class="flex flex-col items-center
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
                            No se encontraron dispositivos
                            con estos filtros.
                        @else
                            Agregá un DVR, NVR o cámara IP
                            para comenzar a configurar
                            esta instalación.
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

    </div>

    {{-- MODAL CREAR / EDITAR DISPOSITIVO --}}

    @if ($showModal)
        @include('livewire.devices.partials.modal')
    @endif

    {{-- MODAL ELIMINAR DISPOSITIVO --}}

    @include('livewire.devices.partials.delete-modal')

</div>
