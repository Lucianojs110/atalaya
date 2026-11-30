<div class="space-y-4 sm:space-y-6">

    {{-- Encabezado --}}
    <div class="flex items-center gap-3">

        <div
            class="flex size-11 shrink-0 items-center justify-center
                    rounded-xl bg-zinc-100 dark:bg-zinc-800">

            <flux:icon.cog-6-tooth class="size-6" />

        </div>

        <div>
            <flux:heading size="xl">
                Configuración
            </flux:heading>

            <flux:subheading>
                Administración general de Atalaya
            </flux:subheading>
        </div>

    </div>

    {{-- Navegación --}}
    <div class="flex gap-2 overflow-x-auto border-b
                border-zinc-200 dark:border-zinc-700">

        <button wire:click="setTab('storage')" @class([
            'flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors',
            'border-blue-500 text-blue-600 dark:text-blue-400' => $tab === 'storage',
            'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' =>
                $tab !== 'storage',
        ])>
            <flux:icon.circle-stack class="size-5" />

            Almacenamiento
        </button>

        <button wire:click="setTab('permissions')" @class([
            'flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors',
            'border-blue-500 text-blue-600 dark:text-blue-400' =>
                $tab === 'permissions',
            'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' =>
                $tab !== 'permissions',
        ])>
            <flux:icon.shield-check class="size-5" />

            Roles y permisos
        </button>

    </div>

    {{-- Contenido --}}
    @if ($tab === 'storage')
        <livewire:settings.storage :key="'settings-storage'" />
    @elseif ($tab === 'permissions')
        <livewire:settings.permissions :key="'settings-permissions'" />
    @endif

</div>
