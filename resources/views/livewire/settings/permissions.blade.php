<div class="space-y-4 sm:space-y-6">

    {{-- Encabezado --}}

    <div class="flex flex-wrap items-center justify-between gap-3">

        <div>

            <flux:heading size="lg">
                Roles y permisos
            </flux:heading>

            <flux:subheading>
                Administrá las funcionalidades disponibles para cada rol.
            </flux:subheading>

        </div>

        @if ($missingPermissions > 0)
            <flux:button variant="primary" size="sm" icon="arrow-path" wire:click="initializePermissions"
                wire:loading.attr="disabled" wire:target="initializePermissions">
                Inicializar permisos
            </flux:button>
        @endif

    </div>

    {{-- Mensajes --}}

    @if (session()->has('permissions-success'))
        <div
            class="rounded-lg border border-green-200 bg-green-50
                    p-3 text-sm text-green-700 dark:border-green-900
                    dark:bg-green-950 dark:text-green-300">

            {{ session('permissions-success') }}

        </div>
    @endif

    {{-- Permisos pendientes --}}

    @if ($missingPermissions > 0)
        <div
            class="flex items-start gap-3 rounded-xl border
                    border-amber-200 bg-amber-50 p-4
                    dark:border-amber-900 dark:bg-amber-950/50">

            <flux:icon.exclamation-triangle class="size-5 shrink-0 text-amber-500" />

            <div>

                <div class="text-sm font-medium text-amber-700
                            dark:text-amber-400">

                    Permisos pendientes de inicializar

                </div>

                <div class="mt-1 text-xs text-amber-600 dark:text-amber-500">

                    Hay {{ $missingPermissions }} permisos del catálogo
                    que todavía no están registrados en la base de datos.

                </div>

            </div>

        </div>
    @endif

    {{-- Estadísticas --}}

    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-4">

        <div class="rounded-xl border border-zinc-200 p-3
                    dark:border-zinc-700">

            <div class="text-xs text-zinc-500">
                Roles
            </div>

            <div class="text-xl font-semibold">
                {{ $roles->count() }}
            </div>

        </div>

        <div class="rounded-xl border border-zinc-200 p-3
                    dark:border-zinc-700">

            <div class="text-xs text-zinc-500">
                Permisos registrados
            </div>

            <div class="text-xl font-semibold">
                {{ count($registeredPermissions) }}
            </div>

        </div>

        <div
            class="col-span-2 rounded-xl border border-zinc-200
                    p-3 dark:border-zinc-700 sm:col-span-1">

            <div class="text-xs text-zinc-500">
                Módulos
            </div>

            <div class="text-xl font-semibold">
                {{ count($permissionGroups) }}
            </div>

        </div>

    </div>

    {{-- Panel principal --}}

    <div class="grid grid-cols-1 items-start gap-4
                lg:grid-cols-[260px_minmax(0,1fr)]">

        {{-- Listado de roles --}}

        <div class="space-y-2 rounded-xl border border-zinc-200
                    p-3 dark:border-zinc-700">

            <flux:heading class="px-1 pb-2">
                Roles disponibles
            </flux:heading>

            @foreach ($roles as $role)
                <button type="button" wire:key="role-{{ $role->id }}" wire:click="selectRole({{ $role->id }})"
                    @class([
                        'flex w-full items-center gap-3 rounded-lg border p-3 text-left transition-colors',
                    
                        'border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/50' =>
                            $roleId === $role->id,
                    
                        'border-transparent hover:bg-zinc-100 dark:hover:bg-zinc-800' =>
                            $roleId !== $role->id,
                    ])>

                    <div @class([
                        'flex size-9 shrink-0 items-center justify-center rounded-lg',
                    
                        'bg-purple-100 text-purple-600 dark:bg-purple-950 dark:text-purple-400' =>
                            $role->name === 'super_admin',
                    
                        'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-400' =>
                            $role->name === 'installer',
                    
                        'bg-green-100 text-green-600 dark:bg-green-950 dark:text-green-400' =>
                            $role->name === 'customer',
                    
                        'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-400' =>
                            $role->name === 'operator',
                    
                        'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' => !in_array($role->name, [
                            'super_admin',
                            'installer',
                            'customer',
                            'operator',
                        ]),
                    ])>

                        <flux:icon
                            :name="match ($role->name) {
                                                            'super_admin' => 'shield-check',
                                                            'installer' => 'wrench-screwdriver',
                                                            'customer' => 'building-office',
                                                            'operator' => 'computer-desktop',
                                                            default => 'eye',
                                                        }"
                            class="size-5" />

                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="truncate text-sm font-medium">

                            {{ $roleLabels[$role->name] ?? $role->name }}

                        </div>

                        <div class="mt-1 text-xs text-zinc-500">

                            {{ $role->users_count }} usuarios

                        </div>

                    </div>

                    @if ($role->name === 'super_admin')
                        <flux:icon.lock-closed class="size-4 text-zinc-400" />
                    @else
                        <span class="text-xs text-zinc-500">

                            {{ $role->permissions_count }}

                        </span>
                    @endif

                </button>
            @endforeach

        </div>

        {{-- Permisos del rol seleccionado --}}

        @if ($selectedRole)

            @php
                $isAdmin = $selectedRole->name === 'super_admin';
            @endphp

            <div wire:key="role-permissions-{{ $selectedRole->id }}"
                class="space-y-4 rounded-xl border border-zinc-200
                       p-4 dark:border-zinc-700 sm:p-5">

                {{-- Cabecera del rol --}}

                <div class="flex flex-wrap items-start justify-between gap-3">

                    <div>

                        <div class="flex flex-wrap items-center gap-2">

                            <flux:heading size="lg">

                                {{ $roleLabels[$selectedRole->name] ?? $selectedRole->name }}

                            </flux:heading>

                            @if ($isAdmin)
                                <flux:badge color="purple" size="sm">
                                    Protegido
                                </flux:badge>
                            @endif

                        </div>

                        <flux:subheading>

                            {{ $roleDescriptions[$selectedRole->name] ?? 'Permisos del rol seleccionado.' }}

                        </flux:subheading>

                    </div>

                    @if (!$isAdmin)
                        <flux:button variant="primary" size="sm" icon="check" wire:click="save"
                            wire:loading.attr="disabled" wire:target="save">
                            Guardar permisos
                        </flux:button>
                    @endif

                </div>

                <flux:separator />

                @if ($isAdmin)
                    <div
                        class="flex items-center gap-2 rounded-lg
                                bg-purple-50 p-3 text-xs text-purple-700
                                dark:bg-purple-950/50 dark:text-purple-400">

                        <flux:icon.shield-check class="size-5 shrink-0" />

                        El administrador tiene acceso completo.
                        Sus permisos no pueden modificarse desde esta pantalla.

                    </div>
                @else
                    <div class="flex flex-wrap items-center justify-between gap-2">

                        <span class="text-sm text-zinc-500">

                            {{ count($selectedPermissions) }} permisos seleccionados

                        </span>

                        <div class="flex flex-wrap gap-1">

                            <flux:button size="sm" variant="ghost" wire:click="selectAll">
                                Seleccionar todos
                            </flux:button>

                            <flux:button size="sm" variant="ghost" wire:click="clearAll">
                                Limpiar
                            </flux:button>

                        </div>

                    </div>
                @endif

                @error('selectedPermissions')
                    <div class="text-sm text-red-500">
                        {{ $message }}
                    </div>
                @enderror

                {{-- Grupos de permisos --}}

                <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">

                    @foreach ($permissionGroups as $group => $permissions)
                        @php

                            $groupNames = array_keys($permissions);

                            $editableNames = array_values(
                                array_diff(array_intersect($groupNames, $registeredPermissions), $protectedPermissions),
                            );

                            $selectedCount = count(array_intersect($groupNames, $selectedPermissions));

                        @endphp

                        <div wire:key="permission-group-{{ md5($group) }}"
                            class="overflow-hidden rounded-xl border
                                   border-zinc-200 dark:border-zinc-700">

                            {{-- Cabecera del grupo --}}

                            <div
                                class="flex items-center justify-between gap-2
                                        border-b border-zinc-200 bg-zinc-50
                                        px-3 py-2.5 dark:border-zinc-700
                                        dark:bg-zinc-800/50">

                                <div class="flex items-center gap-2">

                                    <span class="text-sm font-medium">

                                        {{ $group }}

                                    </span>

                                    <span class="text-xs text-zinc-500">

                                        {{ $selectedCount }}/{{ count($permissions) }}

                                    </span>

                                </div>

                                @if (!$isAdmin && count($editableNames) > 0)
                                    <button type="button"
                                        class="text-xs text-blue-600
                                               hover:underline dark:text-blue-400"
                                        wire:click="toggleGroup('{{ $group }}')">

                                        {{ empty(array_diff($editableNames, $selectedPermissions)) ? 'Quitar todos' : 'Seleccionar' }}

                                    </button>
                                @endif

                            </div>

                            {{-- Permisos --}}

                            <div
                                class="divide-y divide-zinc-100
                                        dark:divide-zinc-800">

                                @foreach ($permissions as $permission => $label)
                                    @php

                                        $registered = in_array($permission, $registeredPermissions);

                                        $protected = in_array($permission, $protectedPermissions);

                                    @endphp

                                    <div wire:key="permission-{{ $permission }}"
                                        class="flex items-center gap-3 px-3 py-3">

                                        @if ($isAdmin)
                                            <flux:icon.check-circle class="size-5 shrink-0 text-green-500" />
                                        @elseif (!$registered || $protected)
                                            <flux:icon.lock-closed class="size-4 shrink-0 text-zinc-400" />
                                        @else
                                            <input type="checkbox" id="permission-{{ $permission }}"
                                                value="{{ $permission }}" wire:model.live="selectedPermissions"
                                                class="size-4 shrink-0 rounded
                                                       border-zinc-300 text-blue-600
                                                       focus:ring-blue-500
                                                       dark:border-zinc-600
                                                       dark:bg-zinc-800" />
                                        @endif

                                        <label for="permission-{{ $permission }}" class="min-w-0 flex-1">

                                            <div class="text-sm">

                                                {{ $label }}

                                            </div>

                                            <div
                                                class="mt-0.5 break-all
                                                        font-mono text-[11px]
                                                        text-zinc-500">

                                                {{ $permission }}

                                            </div>

                                        </label>

                                        @if (!$registered)
                                            <flux:badge size="sm" color="amber">
                                                Pendiente
                                            </flux:badge>
                                        @elseif ($protected && !$isAdmin)
                                            <flux:badge size="sm" color="zinc">
                                                Admin
                                            </flux:badge>
                                        @endif

                                    </div>
                                @endforeach

                            </div>

                        </div>
                    @endforeach

                </div>

                {{-- Guardar --}}

                @if (!$isAdmin)
                    <flux:separator />

                    <div class="flex justify-end">

                        <flux:button variant="primary" icon="check" wire:click="save" wire:loading.attr="disabled"
                            wire:target="save">
                            Guardar permisos
                        </flux:button>

                    </div>
                @endif

            </div>

        @endif

    </div>

</div>
