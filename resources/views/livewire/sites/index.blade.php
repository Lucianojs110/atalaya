<div class="space-y-6" @if (!$showModal && !$showDeleteModal) wire:poll.5s @endif>

    {{-- Cabecera --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <flux:heading size="xl">
                Instalaciones
            </flux:heading>

            <flux:subheading>
                Administrá las instalaciones y sus sistemas de seguridad.
            </flux:subheading>
        </div>

        @can('create', \App\Models\Site::class)
            <flux:button variant="primary" icon="plus" wire:click="create">
                Nueva instalación
            </flux:button>
        @endcan

    </div>

    {{-- Mensajes de éxito --}}
    @if (session()->has('success'))
        <div
            class="rounded-xl border border-green-200
                    bg-green-50 p-4 text-sm text-green-700
                    dark:border-green-900 dark:bg-green-950
                    dark:text-green-400">

            <div class="flex items-center gap-2">
                <flux:icon.check-circle class="size-5" />

                {{ session('success') }}
            </div>

        </div>
    @endif

    {{-- Mensajes de error --}}
    @if (session()->has('error'))
        <div
            class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-700
                    dark:border-red-900 dark:bg-red-950
                    dark:text-red-400">

            <div class="flex items-center gap-2">
                <flux:icon.exclamation-circle class="size-5" />

                {{ session('error') }}
            </div>

        </div>
    @endif

    {{-- Estadísticas --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        {{-- Instalaciones --}}
        <div
            class="rounded-xl border border-zinc-200
                    bg-white p-5
                    dark:border-zinc-700 dark:bg-zinc-900">

            <div class="flex items-center justify-between">

                <flux:text>
                    Instalaciones
                </flux:text>

                <div
                    class="rounded-lg bg-blue-50 p-2
                            text-blue-600 dark:bg-blue-950
                            dark:text-blue-400">

                    <flux:icon.building-office class="size-5" />

                </div>

            </div>

            <div class="mt-3 text-3xl font-semibold">
                {{ $totalSites }}
            </div>

        </div>

        {{-- Activas --}}
        <div
            class="rounded-xl border border-zinc-200
                    bg-white p-5
                    dark:border-zinc-700 dark:bg-zinc-900">

            <div class="flex items-center justify-between">

                <flux:text>
                    Instalaciones activas
                </flux:text>

                <div
                    class="rounded-lg bg-green-50 p-2
                            text-green-600 dark:bg-green-950
                            dark:text-green-400">

                    <flux:icon.check-circle class="size-5" />

                </div>

            </div>

            <div class="mt-3 text-3xl font-semibold">
                {{ $activeSites }}
            </div>

        </div>

        {{-- Cámaras --}}
        <div
            class="rounded-xl border border-zinc-200
                    bg-white p-5
                    dark:border-zinc-700 dark:bg-zinc-900">

            <div class="flex items-center justify-between">

                <flux:text>
                    Cámaras registradas
                </flux:text>

                <div
                    class="rounded-lg bg-blue-50 p-2
                            text-blue-600 dark:bg-blue-950
                            dark:text-blue-400">

                    <flux:icon.video-camera class="size-5" />

                </div>

            </div>

            <div class="mt-3 text-3xl font-semibold">
                {{ $totalCameras }}
            </div>

        </div>

    </div>

    {{-- Listado --}}
    <div
        class="overflow-hidden rounded-xl border
                border-zinc-200 bg-white
                dark:border-zinc-700 dark:bg-zinc-900">

        {{-- Filtros --}}
        <div
            class="flex flex-col gap-3 border-b
                    border-zinc-200 p-4
                    sm:flex-row sm:items-center
                    dark:border-zinc-700">

            <div class="w-full sm:max-w-sm">

                <flux:input icon="magnifying-glass" placeholder="Buscar instalación..."
                    wire:model.live.debounce.300ms="search" clearable />

            </div>

            <div class="w-full sm:w-48">

                <flux:select wire:model.live="status">

                    <flux:select.option value="">
                        Todos los estados
                    </flux:select.option>

                    <flux:select.option value="active">
                        Activas
                    </flux:select.option>

                    <flux:select.option value="inactive">
                        Inactivas
                    </flux:select.option>

                </flux:select>

            </div>

        </div>

        {{-- Tabla escritorio --}}
        <div class="hidden overflow-x-auto md:block">

            <table class="w-full text-left text-sm">

                <thead
                    class="border-b border-zinc-200
                              bg-zinc-50 text-xs font-medium
                              text-zinc-500 dark:border-zinc-700
                              dark:bg-zinc-800 dark:text-zinc-400">

                    <tr>
                        <th class="px-5 py-3">Instalación</th>
                        <th class="px-5 py-3">Propietario</th>
                        <th class="px-5 py-3">Dispositivos</th>
                        <th class="px-5 py-3">Cámaras</th>
                        <th class="px-5 py-3">Estado</th>
                        <th class="px-5 py-3 text-right">Acciones</th>
                    </tr>

                </thead>

                <tbody class="divide-y divide-zinc-200
                              dark:divide-zinc-700">

                    @forelse ($sites as $site)
                        <tr wire:key="site-{{ $site->id }}"
                            class="transition hover:bg-zinc-50
                                   dark:hover:bg-zinc-800/50">

                            {{-- Instalación --}}
                            <td class="px-5 py-4">

                                <div class="flex items-center gap-3">

                                    <div
                                        class="flex size-10 shrink-0
                                                items-center justify-center
                                                rounded-lg bg-blue-50
                                                text-blue-600
                                                dark:bg-blue-950
                                                dark:text-blue-400">

                                        <flux:icon.building-office class="size-5" />

                                    </div>

                                    <div>

                                        <div class="font-semibold">
                                            {{ $site->name }}
                                        </div>

                                        <div class="mt-0.5 text-xs text-zinc-500">

                                            {{ $site->city ?: 'Sin ubicación' }}

                                            @if ($site->province)
                                                , {{ $site->province }}
                                            @endif

                                        </div>

                                    </div>

                                </div>

                            </td>

                            {{-- Propietario --}}
                            <td class="px-5 py-4">

                                <div class="font-medium">
                                    {{ $site->owner?->name ?? 'Sin propietario' }}
                                </div>

                                <div class="text-xs text-zinc-500">
                                    {{ $site->owner?->email }}
                                </div>

                            </td>

                            {{-- Dispositivos --}}
                            <td class="px-5 py-4">
                                {{ $site->devices_count }}
                            </td>

                            {{-- Cámaras --}}
                            <td class="px-5 py-4">
                                {{ $site->cameras_count }}
                            </td>

                            {{-- Estado --}}
                            <td class="px-5 py-4">

                                @if ($site->is_active)
                                    <flux:badge color="green" size="sm">
                                        Activa
                                    </flux:badge>
                                @else
                                    <flux:badge color="zinc" size="sm">
                                        Inactiva
                                    </flux:badge>
                                @endif

                            </td>

                            {{-- Acciones escritorio --}}
                            <td class="px-5 py-4">

                                <div class="flex justify-end gap-1">

                                    {{-- Ver --}}
                                    <flux:button variant="ghost" size="sm" icon="eye"
                                        :href="route('sites.show', $site)" title="Ver instalación"
                                        aria-label="Ver instalación" />

                                    {{-- Editar --}}
                                    @can('update', $site)
                                        <flux:button variant="ghost" size="sm" icon="pencil-square"
                                            wire:click="edit({{ $site->id }})" title="Editar instalación"
                                            aria-label="Editar instalación" />
                                    @endcan

                                    {{-- Eliminar --}}
                                    @if (auth()->user()->isSuperAdmin())
                                        <flux:button variant="ghost" size="sm" icon="trash"
                                            title="Eliminar instalación" aria-label="Eliminar instalación"
                                            class="text-red-600 hover:bg-red-50
                                                   dark:text-red-400
                                                   dark:hover:bg-red-950"
                                            wire:click="confirmDelete({{ $site->id }})"
                                            wire:loading.attr="disabled" wire:target="confirmDelete,deleteSite" />
                                    @endif

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="6" class="px-6 py-14">

                                <div
                                    class="flex flex-col items-center
                                            justify-center gap-3">

                                    <div
                                        class="rounded-xl bg-zinc-100 p-4
                                                dark:bg-zinc-800">

                                        <flux:icon.building-office class="size-8 text-zinc-400" />

                                    </div>

                                    <flux:heading>
                                        No hay instalaciones
                                    </flux:heading>

                                    <flux:text>
                                        No se encontraron instalaciones.
                                    </flux:text>

                                    @can('create', \App\Models\Site::class)
                                        <flux:button size="sm" icon="plus" wire:click="create">
                                            Nueva instalación
                                        </flux:button>
                                    @endcan

                                </div>

                            </td>

                        </tr>
                    @endforelse

                </tbody>

            </table>

        </div>

        {{-- Listado móvil --}}
        <div class="divide-y divide-zinc-200
                    md:hidden dark:divide-zinc-700">

            @forelse ($sites as $site)
                <div class="space-y-3 p-4" wire:key="mobile-site-{{ $site->id }}">

                    {{-- Encabezado instalación --}}
                    <div class="flex items-center gap-3">

                        <div
                            class="flex size-10 shrink-0
                                    items-center justify-center
                                    rounded-lg bg-blue-50
                                    text-blue-600
                                    dark:bg-blue-950
                                    dark:text-blue-400">

                            <flux:icon.building-office class="size-5" />

                        </div>

                        <div class="min-w-0 flex-1">

                            <div class="truncate font-semibold">
                                {{ $site->name }}
                            </div>

                            <div class="truncate text-xs text-zinc-500">
                                {{ $site->city ?: 'Sin ubicación' }}
                            </div>

                        </div>

                        @if ($site->is_active)
                            <flux:badge color="green" size="sm">
                                Activa
                            </flux:badge>
                        @else
                            <flux:badge color="zinc" size="sm">
                                Inactiva
                            </flux:badge>
                        @endif

                    </div>

                    {{-- Información --}}
                    <div
                        class="flex flex-wrap items-center
                                gap-x-4 gap-y-1 text-xs text-zinc-500">

                        <span>
                            {{ $site->owner?->name ?? 'Sin propietario' }}
                        </span>

                        <span class="flex items-center gap-1">

                            <flux:icon.server class="size-4" />

                            {{ $site->devices_count }}

                        </span>

                        <span class="flex items-center gap-1">

                            <flux:icon.video-camera class="size-4" />

                            {{ $site->cameras_count }}

                        </span>

                    </div>

                    {{-- Acciones móvil --}}
                    <div class="flex flex-wrap justify-end gap-2">

                        {{-- Eliminar --}}
                        @if (auth()->user()->isSuperAdmin())
                            <flux:button size="sm" variant="ghost" icon="trash"
                                class="text-red-600 hover:bg-red-50
                                       dark:text-red-400
                                       dark:hover:bg-red-950"
                                wire:click="confirmDelete({{ $site->id }})" wire:loading.attr="disabled"
                                wire:target="confirmDelete,deleteSite">
                                Eliminar
                            </flux:button>
                        @endif

                        {{-- Editar --}}
                        @can('update', $site)
                            <flux:button size="sm" variant="ghost" icon="pencil-square"
                                wire:click="edit({{ $site->id }})">
                                Editar
                            </flux:button>
                        @endcan

                        {{-- Ver instalación --}}
                        <flux:button size="sm" icon="arrow-right" :href="route('sites.show', $site)">
                            Ver instalación
                        </flux:button>

                    </div>

                </div>

            @empty

                <div class="p-8 text-center">

                    <flux:icon.building-office class="mx-auto mb-3 size-8 text-zinc-400" />

                    <flux:heading>
                        No hay instalaciones
                    </flux:heading>

                    <flux:text>
                        No se encontraron resultados.
                    </flux:text>

                </div>
            @endforelse

        </div>

        {{-- Paginación --}}
        @if ($sites->hasPages())
            <div class="border-t border-zinc-200 p-4
                        dark:border-zinc-700">

                {{ $sites->links() }}

            </div>
        @endif

    </div>

    {{-- Modal crear / editar instalación --}}
    <flux:modal name="site-form" wire:model.self="showModal" class="w-full md:min-w-[600px]">

        <form wire:submit="save" class="space-y-6">

            {{-- Encabezado --}}
            <div>

                <flux:heading size="lg">

                    {{ $siteId ? 'Editar instalación' : 'Nueva instalación' }}

                </flux:heading>

                <flux:subheading>

                    Completá los datos generales de la instalación.

                </flux:subheading>

            </div>

            {{-- Datos principales --}}
            <div class="space-y-4">

                <flux:input label="Nombre de la instalación" placeholder="Ej. Comercio central" wire:model="name"
                    required />

                <flux:select label="Propietario" wire:model="owner_id" placeholder="Seleccionar usuario" required>

                    @foreach ($owners as $owner)
                        <flux:select.option value="{{ $owner->id }}">

                            {{ $owner->name }} - {{ $owner->email }}

                        </flux:select.option>
                    @endforeach

                </flux:select>

                <flux:textarea label="Descripción" placeholder="Descripción opcional" wire:model="description"
                    rows="2" />

            </div>

            <flux:separator />

            {{-- Ubicación --}}
            <div class="space-y-4">

                <flux:heading>
                    Ubicación
                </flux:heading>

                <flux:input label="Dirección" placeholder="Calle y número" wire:model="address" />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                    <flux:input label="Ciudad" wire:model="city" />

                    <flux:input label="Provincia" wire:model="province" />

                    <flux:select label="País" wire:model="country">

                        <flux:select.option value="AR">
                            Argentina
                        </flux:select.option>

                        <flux:select.option value="UY">
                            Uruguay
                        </flux:select.option>

                    </flux:select>

                    <flux:input label="Código postal" wire:model="postal_code" />

                </div>

                <flux:select label="Zona horaria" wire:model="timezone">

                    <flux:select.option value="America/Argentina/Buenos_Aires">
                        Argentina (UTC-3)
                    </flux:select.option>

                    <flux:select.option value="America/Montevideo">
                        Uruguay (UTC-3)
                    </flux:select.option>

                    <flux:select.option value="UTC">
                        UTC
                    </flux:select.option>

                </flux:select>

            </div>

            <flux:separator />

            {{-- Estado --}}
            <flux:switch label="Instalación activa" description="Habilita el acceso de los usuarios asignados."
                wire:model="is_active" />

            {{-- Acciones formulario --}}
            <div class="flex justify-end gap-2">

                <flux:button type="button" variant="ghost" wire:click="closeModal">
                    Cancelar
                </flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">

                    {{ $siteId ? 'Guardar cambios' : 'Crear instalación' }}

                </flux:button>

            </div>

        </form>

    </flux:modal>

    {{-- Modal de eliminación --}}
    @include('livewire.sites.partials.delete-modal')

</div>
