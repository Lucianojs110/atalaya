<div class="space-y-4 sm:space-y-6">

    {{-- Encabezado --}}

    <div class="flex items-center justify-between gap-3">

        <div>
            <flux:heading size="lg">
                Almacenamiento
            </flux:heading>

            <flux:subheading>
                Configuración de los destinos de grabaciones y evidencias.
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

    {{-- Resumen de almacenamientos --}}

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">

        @foreach ([['Total', $statistics['total'], 'circle-stack'], ['Activos', $statistics['active'], 'check-circle'], ['Disponibles', $statistics['online'], 'signal'], ['En la nube', $statistics['remote'], 'cloud']] as [$label, $value, $icon])
            <div
                class="flex items-center gap-3 rounded-xl border
                        border-zinc-200 p-3 dark:border-zinc-700">

                <div class="hidden rounded-lg bg-zinc-100 p-2
                            dark:bg-zinc-800 sm:block">

                    <flux:icon :name="$icon" class="size-5 text-zinc-500" />

                </div>

                <div class="flex flex-1 items-center
                            justify-between gap-2 sm:block">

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

    {{-- Destinos de almacenamiento --}}

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">

        @forelse ($locations as $location)

            @php
                $details = $storageDetails[$location->id] ?? [];

                $isLocal = $location->isLocal();

                $isR2 = !$isLocal && $location->disk === 'r2';

                $isConfigured = $details['configured'] ?? false;

                $bucket = $details['bucket'] ?? $location->bucket;

                $endpoint = $details['endpoint'] ?? $location->endpoint;

                $region = $details['region'] ?? $location->region;

                $rootPath = $details['root_path'] ?? $location->root_path;

                $recordingBytes = (int) ($location->recording_bytes ?? 0);

                $formatBytes = static function ($bytes) {
                    $bytes = (float) $bytes;

                    if ($bytes >= 1073741824) {
                        return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
                    }

                    if ($bytes >= 1048576) {
                        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
                    }

                    if ($bytes >= 1024) {
                        return number_format($bytes / 1024, 2, ',', '.') . ' KB';
                    }

                    return number_format($bytes, 0, ',', '.') . ' B';
                };
            @endphp

            <div wire:key="storage-{{ $location->id }}"
                class="flex flex-col rounded-xl border
                       border-zinc-200 dark:border-zinc-700">

                {{-- Información principal --}}

                <div class="flex items-start gap-3 p-4">

                    <div @class([
                        'flex size-11 shrink-0 items-center
                                             justify-center rounded-xl',
                    
                        'bg-blue-50 text-blue-600
                                             dark:bg-blue-950 dark:text-blue-400' => $isLocal,
                    
                        'bg-orange-50 text-orange-600
                                             dark:bg-orange-950 dark:text-orange-400' => $isR2,
                    
                        'bg-zinc-100 text-zinc-600
                                             dark:bg-zinc-800 dark:text-zinc-400' =>
                            !$isLocal && !$isR2,
                    ])>

                        @if ($isLocal)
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

                            @if ($isLocal)
                                Almacenamiento local
                            @elseif ($isR2)
                                Cloudflare R2
                            @else
                                Almacenamiento compatible con S3
                            @endif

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

                <flux:separator />

                {{-- Datos de configuración --}}

                <div class="flex-1 space-y-4 p-4">

                    <div class="grid grid-cols-2 gap-4">

                        <div>

                            <div class="text-xs text-zinc-500">
                                Identificador
                            </div>

                            <div class="mt-1 text-sm font-medium">
                                {{ $location->disk ?: 'Sin configurar' }}
                            </div>

                        </div>

                        <div>

                            <div class="text-xs text-zinc-500">
                                Configuración
                            </div>

                            <div class="mt-1 text-sm font-medium">

                                {{ $isConfigured ? 'Disco de Laravel' : 'Personalizada' }}

                            </div>

                        </div>

                    </div>

                    {{-- Directorio o bucket --}}

                    <div
                        class="space-y-3 rounded-lg bg-zinc-50
                                p-3 dark:bg-zinc-800/50">

                        @if ($isLocal)
                            <div>

                                <div class="mb-1 text-xs text-zinc-500">
                                    Directorio
                                </div>

                                <div class="break-all font-mono text-xs">

                                    {{ $rootPath ?: 'Sin configurar' }}

                                </div>

                            </div>
                        @else
                            <div class="grid grid-cols-2 gap-3">

                                <div>

                                    <div class="mb-1 text-xs text-zinc-500">
                                        Bucket
                                    </div>

                                    <div class="break-all text-sm font-medium">

                                        {{ $bucket ?: 'Sin configurar' }}

                                    </div>

                                </div>

                                <div>

                                    <div class="mb-1 text-xs text-zinc-500">
                                        Región
                                    </div>

                                    <div class="text-sm font-medium">

                                        {{ $region ?: 'auto' }}

                                    </div>

                                </div>

                            </div>

                            @if ($endpoint)
                                <div>

                                    <div class="mb-1 text-xs text-zinc-500">
                                        Endpoint
                                    </div>

                                    <div class="break-all text-xs">

                                        {{ $endpoint }}

                                    </div>

                                </div>
                            @endif

                            @if ($rootPath)
                                <div>

                                    <div class="mb-1 text-xs text-zinc-500">
                                        Prefijo
                                    </div>

                                    <div class="break-all text-xs">

                                        {{ $rootPath }}

                                    </div>

                                </div>
                            @endif
                        @endif

                    </div>

                    {{-- Información de capacidad local --}}

                    @if ($isLocal && $location->capacity_bytes)
                        <div class="space-y-2">

                            <div
                                class="flex items-center justify-between
                                        gap-2 text-xs">

                                <span class="text-zinc-500">
                                    Uso del disco del servidor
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
                                    style="width: {{ min(100, max(0, $location->usage_percentage)) }}%">
                                </div>

                            </div>

                            <div
                                class="flex justify-between gap-2
                                        text-xs text-zinc-500">

                                <span>
                                    {{ $formatBytes($location->used_bytes) }}
                                    usados
                                </span>

                                <span>
                                    {{ $formatBytes($location->available_bytes) }}
                                    libres
                                </span>

                            </div>

                        </div>
                    @endif

                    {{-- Grabaciones asociadas --}}

                    <div
                        class="grid grid-cols-2 divide-x
                                divide-zinc-200 rounded-lg border
                                border-zinc-200 dark:divide-zinc-700
                                dark:border-zinc-700">

                        <div class="p-3">

                            <div class="text-xs text-zinc-500">
                                Grabaciones asociadas
                            </div>

                            <div class="mt-1 text-lg font-semibold">

                                {{ number_format($location->recordings_count, 0, ',', '.') }}

                            </div>

                        </div>

                        <div class="p-3">

                            <div class="text-xs text-zinc-500">
                                Tamaño registrado
                            </div>

                            <div class="mt-1 text-lg font-semibold">

                                {{ $formatBytes($recordingBytes) }}

                            </div>

                        </div>

                    </div>

                    {{-- Última comprobación --}}

                    <div class="flex items-center gap-2
                                text-xs text-zinc-500">

                        <flux:icon.clock class="size-4 shrink-0" />

                        @if ($location->last_checked_at)
                            <span>

                                Última comprobación:

                                {{ $location->last_checked_at->diffForHumans() }}

                            </span>
                        @else
                            <span>
                                Conexión sin comprobar
                            </span>
                        @endif

                    </div>

                    @if ($location->last_error)
                        <div
                            class="flex items-start gap-2 rounded-lg
                                    bg-red-50 p-3 text-xs text-red-600
                                    dark:bg-red-950 dark:text-red-400">

                            <flux:icon.exclamation-triangle class="size-4 shrink-0" />

                            <span>
                                {{ $location->last_error }}
                            </span>

                        </div>
                    @endif

                </div>

                <flux:separator />

                {{-- Acciones --}}

                <div class="flex flex-wrap items-center
                            justify-between gap-2 p-3">

                    <div class="flex flex-wrap items-center gap-1">

                        <flux:button size="sm" variant="ghost" icon="pencil-square"
                            wire:click="edit({{ $location->id }})">
                            Editar
                        </flux:button>

                        @if ($location->is_active)
                            <flux:button size="sm" variant="ghost" icon="arrow-path"
                                wire:click="checkConnection({{ $location->id }})" wire:loading.attr="disabled"
                                wire:target="checkConnection">

                                <span wire:loading.remove wire:target="checkConnection({{ $location->id }})">
                                    Comprobar
                                </span>

                                <span wire:loading wire:target="checkConnection({{ $location->id }})">
                                    Comprobando...
                                </span>

                            </flux:button>
                        @endif

                    </div>

                    @if (!$location->is_default)
                        <flux:dropdown position="bottom" align="end">

                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" />

                            <flux:menu>

                                @if ($location->is_active)
                                    <flux:menu.item icon="star" wire:click="setDefault({{ $location->id }})">
                                        Establecer predeterminado
                                    </flux:menu.item>
                                @endif

                                <flux:menu.item icon="power" wire:click="toggleActive({{ $location->id }})">

                                    {{ $location->is_active ? 'Desactivar' : 'Activar' }}

                                </flux:menu.item>

                            </flux:menu>

                        </flux:dropdown>
                    @endif

                </div>

            </div>

        @empty

            <div
                class="col-span-full flex flex-col items-center
                        justify-center gap-3 rounded-xl border
                        border-dashed border-zinc-300 py-12
                        text-center dark:border-zinc-700">

                <div class="rounded-xl bg-zinc-100 p-4
                            dark:bg-zinc-800">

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

    {{-- Modal de configuración --}}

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
                        S3 / Cloudflare R2
                    </flux:select.option>

                </flux:select>

                <flux:input label="Identificador del disco" wire:model.live.blur="disk"
                    placeholder="local, s3, r2" />

            </div>

            @php
                $configuredDisk =
                    $driver === 's3' && filled($disk) && config("filesystems.disks.{$disk}.driver") === 's3';
            @endphp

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

                        {{ $disk === 'r2' ? 'Configuración Cloudflare R2' : 'Configuración S3' }}

                    </flux:heading>

                    @if ($configuredDisk)
                        <div
                            class="flex items-start gap-3 rounded-lg
                                    border border-zinc-200 bg-zinc-50
                                    p-3 dark:border-zinc-700
                                    dark:bg-zinc-800/50">

                            <flux:icon.information-circle class="size-5 shrink-0 text-zinc-500" />

                            <div>

                                <div class="text-sm font-medium">
                                    Disco configurado en Laravel
                                </div>

                                <div class="mt-1 text-xs text-zinc-500">

                                    La conexión y las credenciales se
                                    obtienen de la configuración del disco
                                    {{ $disk }}.

                                </div>

                            </div>

                        </div>
                    @endif

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                        <flux:input label="Bucket" wire:model="bucket" placeholder="atalaya-recordings"
                            :readonly="$configuredDisk" />

                        <flux:input label="Región" wire:model="region" placeholder="auto"
                            :readonly="$configuredDisk" />

                    </div>

                    <flux:input label="Endpoint" wire:model="endpoint"
                        placeholder="https://account-id.r2.cloudflarestorage.com" :readonly="$configuredDisk" />

                    <flux:input label="Directorio o prefijo (opcional)" wire:model="rootPath"
                        placeholder="recordings" :readonly="$configuredDisk" />

                    @unless ($configuredDisk)
                        <flux:input label="Access Key" type="password" wire:model="accessKey"
                            autocomplete="new-password" viewable />

                        <flux:input label="Secret Key" type="password" wire:model="secretKey"
                            autocomplete="new-password" viewable />

                        @if ($storageId)
                            <flux:text size="sm">

                                Dejá ambas credenciales vacías para
                                conservar las existentes.

                            </flux:text>
                        @endif
                    @endunless

                </div>

            @endif

            <flux:separator />

            <div class="space-y-4">

                <flux:switch wire:model="isActive" label="Almacenamiento activo"
                    description="Disponible para nuevos trabajos." />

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
