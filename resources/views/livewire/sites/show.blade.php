<div class="space-y-3 sm:space-y-6">

    {{-- Volver --}}
    <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('sites.index')">

        Instalaciones

    </flux:button>

    {{-- Cabecera --}}
    <div class="flex items-center justify-between gap-3">

        <div class="flex min-w-0 items-center gap-3 sm:gap-4">

            <div
                class="flex size-10 shrink-0 items-center
                       justify-center rounded-xl bg-blue-50
                       text-blue-600 sm:size-14
                       dark:bg-blue-950 dark:text-blue-400">

                <flux:icon.building-office class="size-5 sm:size-7" />

            </div>

            <div class="min-w-0">

                <div class="flex flex-wrap items-center gap-2">

                    <flux:heading size="xl">
                        {{ $site->name }}
                    </flux:heading>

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

                <flux:subheading>

                    {{ $site->city ?: 'Sin ubicación' }}

                    @if ($site->province)
                        , {{ $site->province }}
                    @endif

                </flux:subheading>

            </div>

        </div>

    </div>

    {{-- Estadísticas --}}
    <div class="grid grid-cols-2 gap-2 sm:gap-4 lg:grid-cols-4">

        @foreach ([['Dispositivos', $site->devices_count, 'server'], ['Cámaras', $site->cameras_count, 'video-camera'], ['Gateways', $site->gateways_count, 'globe-alt'], ['Usuarios', $site->users_count, 'users']] as [$label, $count, $icon])
            <div
                class="rounded-lg border border-zinc-200
                       bg-white p-2.5
                       sm:rounded-xl sm:p-5
                       dark:border-zinc-700 dark:bg-zinc-900">

                <div class="flex items-center justify-between
                           gap-2 sm:block">

                    <div class="flex min-w-0 items-center
                                gap-2 sm:justify-between">

                        <flux:icon :name="$icon"
                            class="size-4 shrink-0 text-blue-500
                                   sm:order-last sm:size-5" />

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

    {{-- Información general desplegable --}}
    <div x-data="{ expanded: false }"
        class="overflow-hidden rounded-xl
               border border-zinc-200 bg-white
               dark:border-zinc-700 dark:bg-zinc-900">

        {{-- Encabezado desplegable --}}
        <button type="button" @click="expanded = !expanded" :aria-expanded="expanded"
            class="flex w-full items-center justify-between
                   gap-3 px-3 py-3 text-left
                   transition-colors hover:bg-zinc-50
                   sm:px-5 sm:py-4
                   dark:hover:bg-zinc-800/50">

            <div class="flex items-center gap-2.5">

                <flux:icon.information-circle class="size-5 shrink-0 text-zinc-500" />

                <flux:heading>
                    Información general
                </flux:heading>

            </div>

            <flux:icon.chevron-down
                class="size-4 shrink-0 text-zinc-500
                       transition-transform duration-200"
                x-bind:class="{ 'rotate-180': expanded }" />

        </button>

        {{-- Contenido --}}
        <div x-show="expanded" x-collapse x-cloak>

            <div
                class="border-t border-zinc-200
                       px-3 py-4 sm:p-5
                       dark:border-zinc-700">

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                    {{-- Propietario --}}
                    <div>

                        <flux:text>
                            Propietario
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">
                            {{ $site->owner?->name ?? 'Sin propietario' }}
                        </div>

                        @if ($site->owner?->email)
                            <flux:text class="break-all">
                                {{ $site->owner->email }}
                            </flux:text>
                        @endif

                    </div>

                    {{-- Dirección --}}
                    <div>

                        <flux:text>
                            Dirección
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">
                            {{ $site->address ?: 'Sin dirección' }}
                        </div>

                    </div>

                    {{-- Ciudad --}}
                    <div>

                        <flux:text>
                            Ciudad
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">
                            {{ $site->city ?: 'Sin especificar' }}
                        </div>

                    </div>

                    {{-- Provincia --}}
                    <div>

                        <flux:text>
                            Provincia
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">
                            {{ $site->province ?: 'Sin especificar' }}
                        </div>

                    </div>

                    {{-- País --}}
                    <div>

                        <flux:text>
                            País
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">

                            {{ match ($site->country) {
                                'AR' => 'Argentina',
                                'UY' => 'Uruguay',
                                default => $site->country ?: 'Sin especificar',
                            } }}

                        </div>

                    </div>

                    {{-- Zona horaria --}}
                    <div>

                        <flux:text>
                            Zona horaria
                        </flux:text>

                        <div class="mt-1 text-sm font-medium">
                            {{ $site->timezone ?: 'Sin especificar' }}
                        </div>

                    </div>

                    {{-- Descripción --}}
                    <div class="sm:col-span-2">

                        <flux:text>
                            Descripción
                        </flux:text>

                        <div class="mt-1 whitespace-pre-line text-sm">
                            {{ $site->description ?: 'Sin descripción' }}
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    {{-- Dispositivos --}}
    <livewire:sites.devices :site="$site" :key="'site-devices-' . $site->id" @devices-updated="$refresh" />

</div>
