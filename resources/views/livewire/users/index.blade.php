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

                <flux:icon.users class="size-5 sm:size-7" />

            </div>

            <div>

                <flux:heading size="xl">
                    Usuarios
                </flux:heading>

                <flux:subheading>
                    Administración de usuarios y accesos.
                </flux:subheading>

            </div>

        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">

            Agregar usuario

        </flux:button>

    </div>

    {{-- Mensaje de confirmación --}}
    @if (session()->has('user-success'))
        <div
            class="flex items-center gap-2 rounded-lg
                    border border-green-200 bg-green-50
                    p-3 text-sm text-green-700
                    dark:border-green-900 dark:bg-green-950
                    dark:text-green-400">

            <flux:icon.check-circle class="size-5 shrink-0" />

            {{ session('user-success') }}

        </div>
    @endif

    {{-- Estadísticas --}}
    <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">

        @foreach ([['Usuarios', $statistics['total'], 'users', 'text-blue-500'], ['Administradores', $statistics['admins'], 'shield-check', 'text-purple-500'], ['Instaladores', $statistics['installers'], 'wrench-screwdriver', 'text-amber-500'], ['Clientes', $statistics['customers'], 'building-office', 'text-green-500']] as [$label, $count, $icon, $color])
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
        <div class="mb-4 space-y-3">

            <div class="flex flex-col gap-2 sm:flex-row">

                <div class="min-w-0 flex-1">

                    <flux:input icon="magnifying-glass" placeholder="Buscar por nombre o correo..."
                        wire:model.live.debounce.300ms="search" clearable />

                </div>

                <div class="flex items-center gap-2">

                    <div class="min-w-0 flex-1 sm:w-48">

                        <flux:select wire:model.live="filterRole">

                            <flux:select.option value="">
                                Todos los roles
                            </flux:select.option>

                            @foreach ($roles as $item)
                                <flux:select.option value="{{ $item->name }}">

                                    {{ $roleLabels[$item->name] ?? $item->name }}

                                </flux:select.option>
                            @endforeach

                        </flux:select>

                    </div>

                    <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" title="Actualizar listado" />

                </div>

            </div>

            @if ($search || $filterRole)
                <div class="flex justify-end">

                    <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="clearFilters">

                        Limpiar filtros

                    </flux:button>

                </div>
            @endif

        </div>

        <flux:separator class="mb-3" />

        @if ($users->isNotEmpty())

            {{-- Tabla escritorio --}}
            <div class="hidden overflow-x-auto md:block">

                <table class="w-full text-left text-sm">

                    <thead
                        class="border-b border-zinc-200
                                  text-zinc-500 dark:border-zinc-700
                                  dark:text-zinc-400">

                        <tr>

                            <th class="px-3 py-3 font-medium">
                                Usuario
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Rol
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Instalaciones
                            </th>

                            <th class="px-3 py-3 font-medium">
                                Fecha de alta
                            </th>

                            <th class="px-3 py-3 text-right font-medium">
                                Acciones
                            </th>

                        </tr>

                    </thead>

                    <tbody class="divide-y divide-zinc-200
                                  dark:divide-zinc-700">

                        @foreach ($users as $user)
                            <tr wire:key="user-row-{{ $user->id }}"
                                class="transition-colors hover:bg-zinc-50
                                       dark:hover:bg-zinc-800/50">

                                {{-- Usuario --}}
                                <td class="px-3 py-3">

                                    <div class="flex items-center gap-3">

                                        <div
                                            class="flex size-10 shrink-0
                                                    items-center justify-center
                                                    rounded-lg bg-blue-50
                                                    font-semibold text-blue-600
                                                    dark:bg-blue-950
                                                    dark:text-blue-400">

                                            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}

                                        </div>

                                        <div class="min-w-0">

                                            <div class="flex items-center gap-2">

                                                <span class="font-medium">
                                                    {{ $user->name }}
                                                </span>

                                                @if ($user->id === auth()->id())
                                                    <flux:badge size="sm" color="zinc">
                                                        Vos
                                                    </flux:badge>
                                                @endif

                                            </div>

                                            <div class="text-xs text-zinc-500">
                                                {{ $user->email }}
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                {{-- Roles --}}
                                <td class="px-3 py-3">

                                    <div class="flex flex-wrap gap-1">

                                        @forelse ($user->roles as $userRole)
                                            <flux:badge size="sm"
                                                :color="match ($userRole->name) {
                                                                                                    'super_admin' => 'purple',
                                                                                                    'installer' => 'amber',
                                                                                                    'customer' => 'green',
                                                                                                    'operator' => 'blue',
                                                                                                    default => 'zinc',
                                                                                                }">

                                                {{ $roleLabels[$userRole->name] ?? $userRole->name }}

                                            </flux:badge>

                                        @empty

                                            <flux:badge size="sm" color="zinc">
                                                Sin rol
                                            </flux:badge>
                                        @endforelse

                                    </div>

                                </td>

                                {{-- Instalaciones --}}
                                <td class="px-3 py-3">

                                    @if ($user->isSuperAdmin())
                                        <span class="text-sm">
                                            Todas
                                        </span>
                                    @else
                                        <div class="text-sm">

                                            {{ $user->owned_sites_count }}
                                            propias

                                        </div>

                                        <div class="text-xs text-zinc-500">

                                            {{ $user->assigned_sites_count }}
                                            asignadas

                                        </div>
                                    @endif

                                </td>

                                {{-- Fecha de alta --}}
                                <td class="px-3 py-3">

                                    <span class="text-zinc-500">

                                        {{ $user->created_at?->format('d/m/Y') ?? '—' }}

                                    </span>

                                </td>

                                {{-- Acciones --}}
                                <td class="px-3 py-3 text-right">

                                    <flux:button variant="ghost" size="sm" icon="pencil-square"
                                        wire:click="edit({{ $user->id }})">

                                        Editar

                                    </flux:button>

                                </td>

                            </tr>
                        @endforeach

                    </tbody>

                </table>

            </div>

            {{-- Listado móvil --}}
            <div class="space-y-2 md:hidden">

                @foreach ($users as $user)
                    <div wire:key="user-mobile-{{ $user->id }}"
                        class="rounded-lg border border-zinc-200
                               p-2.5 dark:border-zinc-700">

                        <div class="flex items-start gap-2.5">

                            {{-- Avatar --}}
                            <div
                                class="flex size-9 shrink-0
                                        items-center justify-center
                                        rounded-lg bg-blue-50
                                        font-semibold text-blue-600
                                        dark:bg-blue-950
                                        dark:text-blue-400">

                                {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}

                            </div>

                            {{-- Información --}}
                            <div class="min-w-0 flex-1">

                                <div class="flex flex-wrap items-center gap-1.5">

                                    <span class="truncate text-sm font-medium">

                                        {{ $user->name }}

                                    </span>

                                    @if ($user->id === auth()->id())
                                        <flux:badge size="sm" color="zinc">
                                            Vos
                                        </flux:badge>
                                    @endif

                                </div>

                                <div class="mt-0.5 truncate text-xs text-zinc-500">

                                    {{ $user->email }}

                                </div>

                                <div class="mt-1.5 flex flex-wrap gap-1">

                                    @forelse ($user->roles as $userRole)
                                        <flux:badge size="sm"
                                            :color="match ($userRole->name) {
                                                                                            'super_admin' => 'purple',
                                                                                            'installer' => 'amber',
                                                                                            'customer' => 'green',
                                                                                            'operator' => 'blue',
                                                                                            default => 'zinc',
                                                                                        }">

                                            {{ $roleLabels[$userRole->name] ?? $userRole->name }}

                                        </flux:badge>

                                    @empty

                                        <flux:badge size="sm" color="zinc">
                                            Sin rol
                                        </flux:badge>
                                    @endforelse

                                </div>

                                <div class="mt-1.5 text-xs text-zinc-500">

                                    @if ($user->isSuperAdmin())
                                        Todas las instalaciones
                                    @else
                                        {{ $user->owned_sites_count }} propias
                                        ·
                                        {{ $user->assigned_sites_count }} asignadas
                                    @endif

                                </div>

                            </div>

                            {{-- Acción --}}
                            <flux:button variant="ghost" size="sm" icon="pencil-square"
                                wire:click="edit({{ $user->id }})" title="Editar usuario" />

                        </div>

                    </div>
                @endforeach

            </div>

            {{-- Paginación --}}
            @if ($users->hasPages())
                <div class="mt-4">

                    {{ $users->links() }}

                </div>
            @endif
        @else
            {{-- Estado vacío --}}
            <div class="flex flex-col items-center
                        justify-center gap-3 py-12 text-center">

                <div class="rounded-xl bg-zinc-100 p-4
                            dark:bg-zinc-800">

                    <flux:icon.users class="size-8 text-zinc-400" />

                </div>

                <flux:heading>
                    No hay usuarios
                </flux:heading>

                <flux:text>

                    @if ($search || $filterRole)
                        No se encontraron usuarios con estos filtros.
                    @else
                        Todavía no hay usuarios registrados.
                    @endif

                </flux:text>

                @if ($search || $filterRole)
                    <flux:button variant="ghost" size="sm" wire:click="clearFilters">

                        Limpiar filtros

                    </flux:button>
                @else
                    <flux:button variant="primary" size="sm" icon="plus" wire:click="create">

                        Agregar usuario

                    </flux:button>
                @endif

            </div>

        @endif

    </div>

    {{-- Modal crear / editar --}}
    <flux:modal wire:model.self="showModal" class="w-full md:min-w-[500px] md:max-w-[600px]">

        <form wire:submit="save" class="space-y-5">

            {{-- Cabecera --}}
            <div>

                <flux:heading size="lg">

                    {{ $userId ? 'Editar usuario' : 'Agregar usuario' }}

                </flux:heading>

                <flux:subheading>

                    Configurá los datos y el rol del usuario.

                </flux:subheading>

            </div>

            <flux:separator />

            {{-- Información personal --}}
            <div class="space-y-4">

                <flux:heading>
                    Información personal
                </flux:heading>

                <flux:input label="Nombre completo" placeholder="Nombre y apellido" wire:model="name" />

                <flux:input type="email" label="Correo electrónico" placeholder="usuario@ejemplo.com"
                    wire:model="email" />

                <flux:select label="Rol" wire:model="role" :disabled="$userId === auth()->id()">

                    @foreach ($roles as $item)
                        <flux:select.option value="{{ $item->name }}">

                            {{ $roleLabels[$item->name] ?? $item->name }}

                        </flux:select.option>
                    @endforeach

                </flux:select>

                @if ($userId === auth()->id())
                    <flux:text class="text-xs">

                        No podés modificar tu propio rol de administrador.

                    </flux:text>
                @endif

            </div>

            <flux:separator />

            {{-- Contraseña --}}
            <div class="space-y-4">

                <flux:heading>

                    {{ $userId ? 'Cambiar contraseña' : 'Contraseña' }}

                </flux:heading>

                @if ($userId)
                    <flux:text class="text-sm">

                        Dejá estos campos vacíos si querés conservar
                        la contraseña actual.

                    </flux:text>
                @endif

                <flux:input type="password" label="Contraseña" placeholder="Mínimo 8 caracteres"
                    wire:model="password" autocomplete="new-password" viewable />

                <flux:input type="password" label="Confirmar contraseña" wire:model="password_confirmation"
                    autocomplete="new-password" viewable />

            </div>

            <flux:separator />

            {{-- Acciones --}}
            <div class="flex justify-end gap-2">

                <flux:button variant="ghost" wire:click="closeModal" type="button">

                    Cancelar

                </flux:button>

                <flux:button variant="primary" type="submit" icon="check">

                    {{ $userId ? 'Guardar cambios' : 'Crear usuario' }}

                </flux:button>

            </div>

        </form>

    </flux:modal>

</div>
