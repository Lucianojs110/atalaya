<div class="space-y-4 sm:space-y-6">

    {{-- Encabezado --}}

    <div class="flex items-center justify-between gap-3">

        <div>
            <flux:heading size="lg">
                Almacenamiento
            </flux:heading>

            <flux:subheading>
                Destinos de grabaciones y evidencias.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" size="sm" wire:click="create">
            Agregar
        </flux:button>

    </div>

    {{-- Mensajes --}}

    @if (session()->has('storage-success'))
        <div
            class="rounded-lg border border-green-200 bg-green-50
                    p-3 text-sm text-green-700 dark:border-green-900
                    dark:bg-green-950 dark:text-green-300">

            {{ session('storage-success') }}

        </div>
    @endif

    @if (session()->has('storage-error'))
        <div
            class="rounded-lg border border-red-200 bg-red-50
                    p-3 text-sm text-red-700 dark:border-red-900
                    dark:bg-red-950 dark:text-red-300">

            {{ session('storage-error') }}

        </div>
    @endif

    {{-- Estadísticas --}}

    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-4">

        @foreach ([['Total', $statistics['total'], 'circle-stack'], ['Activos', $statistics['active'], 'check-circle'], ['Disponibles', $statistics['online'], 'signal'], ['En la nube', $statistics['remote'], 'cloud']] as [$label, $value, $icon])
            <div
                class="flex items-center gap-3 rounded-xl border
                        border-zinc-200 p-3 dark:border-zinc-700">

                <div class="hidden rounded-lg bg-zinc-100 p-2
                            dark:bg-zinc-800 sm:block">

                    <flux:icon :name="$icon" class="size-5 text-zinc-500" />

                </div>

                <div class="flex flex-1 items-center justify-between
                            gap-2 sm:block">

                    <div class="text-xs text-zinc-500">
                        {{ $label }}
                    </div>

                    <div class="text-xl font-semibold">
                        {{ $value }}
                    </div>

                </div>

            </div>
        @endforeach

    </div>

    {{-- Destinos --}}

    <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">

        @forelse ($locations as $location)

            <div wire:key="storage-{{ $location->id }}"
                class="space-y-4 rounded-xl border border-zinc-200
                       p-4 dark:border-zinc-700">

                {{-- Información principal --}}

                <div class="flex items-start gap-3">

                    <div
                        class="flex size-11 shrink-0 items-center
                                justify-center rounded-xl bg-blue-50
                                text-blue-600 dark:bg-blue-950
                                dark:text-blue-400">

                        @if ($location->isLocal())
                            <flux:icon.circle-stack class="size-6" />
                        @else
                            <flux:icon.cloud class="size-6" />
                        @endif

                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="flex flex-wrap items-center gap-2">

                            <flux:heading>
                                {{ $location->name }}
                            </flux:heading>

                            @if ($location->is_default)
                                <flux:badge size="sm" color="blue">
                                    Predeterminado
                                </flux:badge>
                            @endif

                        </div>

                        <div class="mt-1 text-xs text-zinc-500">

                            {{ $location->isLocal() ? 'Almacenamiento local' : 'Compatible con S3' }}

                        </div>

                    </div>

                    <flux:badge size="sm"
                        :color="!$location->is_active
                                                    ? 'zinc'
                                                    : match ($location->status) {
                                                        'online' => 'green',
                                                        'offline' => 'red',
                                                        'error' => 'amber',
                                                        default => 'zinc',
                                                    }">

                        {{ $location->is_active ? $location->status_label : 'Inactivo' }}

                    </flux:badge>

                </div>

                {{-- Ubicación --}}

                <div class="rounded-lg bg-zinc-50 p-3
                            text-xs dark:bg-zinc-800/50">

                    @if ($location->isLocal())
                        <div class="mb-1 text-zinc-500">
                            Directorio
                        </div>

                        <div class="break-all font-mono">
                            {{ $location->root_path ?: 'Sin configurar' }}
                        </div>
                    @else
                        <div class="mb-1 text-zinc-500">
                            Bucket
                        </div>

                        <div class="break-all font-medium">
                            {{ $location->bucket }}
                        </div>

                        @if ($location->endpoint)
                            <div class="mt-1 break-all text-zinc-500">
                                {{ $location->endpoint }}
                            </div>
                        @endif
                    @endif

                </div>

                {{-- Capacidad --}}

                @if ($location->capacity_bytes)
                    <div class="space-y-2">

                        <div class="flex justify-between text-xs">

                            <span class="text-zinc-500">
                                Espacio utilizado
                            </span>

                            <span class="font-medium">
                                {{ $location->usage_percentage }}%
                            </span>

                        </div>

                        <div
                            class="h-2 overflow-hidden rounded-full
                                    bg-zinc-200 dark:bg-zinc-800">

                            <div @class([
                                'h-full rounded-full transition-all',
                                'bg-blue-500' => $location->usage_percentage < 80,
                                'bg-amber-500' =>
                                    $location->usage_percentage >= 80 && $location->usage_percentage < 95,
                                'bg-red-500' => $location->usage_percentage >= 95,
                            ])
                                style="width: {{ min(100, max(0, $location->usage_percentage)) }}%"></div>

                        </div>

                        <div class="flex justify-between text-xs text-zinc-500">

                            <span>
                                {{ number_format($location->used_gb, 2) }} GB usados
                            </span>

                            <span>
                                {{ number_format($location->available_gb, 2) }} GB libres
                            </span>

                        </div>

                    </div>
                @endif

                {{-- Información adicional --}}

                <div class="flex flex-wrap justify-between gap-2
                            text-xs text-zinc-500">

                    <span>
                        {{ $location->recordings_count }} grabaciones
                    </span>

                    <span>
                        @if ($location->last_checked_at)
                            Comprobado:
                            {{ $location->last_checked_at->diffForHumans() }}
                        @else
                            Sin comprobar
                        @endif
                    </span>

                </div>

                @if ($location->last_error)
                    <div
                        class="rounded-lg bg-red-50 p-2 text-xs
                                text-red-600 dark:bg-red-950
                                dark:text-red-400">

                        {{ $location->last_error }}

                    </div>
                @endif

                <flux:separator />

                {{-- Acciones --}}

                <div class="flex flex-wrap items-center justify-between gap-2">

                    <div class="flex flex-wrap items-center gap-1">

                        <flux:button size="sm" variant="ghost" icon="pencil-square"
                            wire:click="edit({{ $location->id }})">
                            Editar
                        </flux:button>

                        @if ($location->is_active)
                            <flux:button size="sm" variant="ghost" icon="arrow-path"
                                wire:click="checkConnection({{ $location->id }})" wire:loading.attr="disabled"
                                wire:target="checkConnection">
                                Comprobar
                            </flux:button>
                        @endif

                    </div>

                    <flux:dropdown position="bottom" align="end">

                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" />

                        <flux:menu>

                            @if (!$location->is_default && $location->is_active)
                                <flux:menu.item icon="star" wire:click="setDefault({{ $location->id }})">
                                    Establecer predeterminado
                                </flux:menu.item>
                            @endif

                            @if (!$location->is_default)
                                <flux:menu.item icon="power" wire:click="toggleActive({{ $location->id }})">

                                    {{ $location->is_active ? 'Desactivar' : 'Activar' }}

                                </flux:menu.item>
                            @endif

                        </flux:menu>

                    </flux:dropdown>

                </div>

            </div>

        @empty

            <div
                class="col-span-full flex flex-col items-center
                        justify-center gap-3 rounded-xl border
                        border-dashed border-zinc-300 py-12
                        text-center dark:border-zinc-700">

                <div class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-800">

                    <flux:icon.circle-stack class="size-8 text-zinc-400" />

                </div>

                <flux:heading>
                    No hay almacenamientos configurados
                </flux:heading>

                <flux:text>
                    Agregá un disco local o un servicio en la nube.
                </flux:text>

                <flux:button variant="primary" icon="plus" size="sm" wire:click="create">
                    Agregar almacenamiento
                </flux:button>

            </div>

        @endforelse

    </div>

    {{-- Modal --}}

    <flux:modal wire:model.self="showModal" class="w-full md:min-w-[600px] md:max-w-[700px]">

        <form wire:submit="save" class="space-y-5">

            <div>

                <flux:heading size="lg">

                    {{ $storageId ? 'Editar almacenamiento' : 'Agregar almacenamiento' }}

                </flux:heading>

                <flux:subheading>
                    Configurá el destino de los archivos.
                </flux:subheading>

            </div>

            <flux:separator />

            <flux:input label="Nombre" placeholder="Ej. Servidor principal" wire:model="name" />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:select label="Tipo de almacenamiento" wire:model.live="driver">

                    <flux:select.option value="local">
                        Disco local
                    </flux:select.option>

                    <flux:select.option value="s3">
                        S3 compatible
                    </flux:select.option>

                </flux:select>

                <flux:input label="Identificador del disco" wire:model="disk" placeholder="local" />

            </div>

            @if ($driver === 'local')

                <div class="space-y-3">

                    <flux:heading>
                        Configuración local
                    </flux:heading>

                    <flux:input label="Directorio de almacenamiento" wire:model="rootPath"
                        placeholder="/var/storage/recordings" />

                    <flux:text size="sm">
                        El directorio debe existir y tener permisos
                        de lectura y escritura.
                    </flux:text>

                </div>
            @else
                <div class="space-y-4">

                    <flux:heading>
                        Configuración S3
                    </flux:heading>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                        <flux:input label="Bucket" wire:model="bucket" placeholder="atalaya-recordings" />

                        <flux:input label="Región" wire:model="region" placeholder="auto" />

                    </div>

                    <flux:input label="Endpoint" wire:model="endpoint"
                        placeholder="https://account-id.r2.cloudflarestorage.com" />

                    <flux:input label="Directorio o prefijo (opcional)" wire:model="rootPath"
                        placeholder="recordings" />

                    <flux:input label="Access Key" type="password" wire:model="accessKey"
                        autocomplete="new-password" viewable />

                    <flux:input label="Secret Key" type="password" wire:model="secretKey"
                        autocomplete="new-password" viewable />

                    @if ($storageId)
                        <flux:text size="sm">
                            Dejá ambas credenciales vacías para conservar
                            las existentes.
                        </flux:text>
                    @endif

                </div>

            @endif

            <flux:separator />

            <div class="space-y-4">

                <flux:switch wire:model="isActive" label="Almacenamiento activo"
                    description="Disponible para nuevos trabajos de grabación." />

                <flux:switch wire:model="isDefault" label="Almacenamiento predeterminado"
                    description="Destino preferido para nuevas grabaciones." />

                @error('isActive')
                    <div class="text-sm text-red-500">
                        {{ $message }}
                    </div>
                @enderror

                @error('isDefault')
                    <div class="text-sm text-red-500">
                        {{ $message }}
                    </div>
                @enderror

            </div>

            <flux:separator />

            <div class="flex justify-end gap-2">

                <flux:button type="button" variant="ghost" wire:click="closeModal">
                    Cancelar
                </flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                    Guardar
                </flux:button>

            </div>

        </form>

    </flux:modal>

</div>
