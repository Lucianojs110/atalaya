<div class="space-y-6">

    {{-- Volver --}}
    <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('sites.index')">

        Instalaciones

    </flux:button>

    {{-- Cabecera --}}
    <div class="flex flex-col gap-4 sm:flex-row
                sm:items-center sm:justify-between">

        <div class="flex items-center gap-4">

            <div
                class="flex size-14 items-center
                        justify-center rounded-xl bg-blue-50
                        text-blue-600 dark:bg-blue-950
                        dark:text-blue-400">

                <flux:icon.building-office class="size-7" />

            </div>

            <div>

                <div class="flex flex-wrap items-center gap-3">

                    <flux:heading size="xl">
                        {{ $site->name }}
                    </flux:heading>

                    @if ($site->is_active)
                        <flux:badge color="green">
                            Activa
                        </flux:badge>
                    @else
                        <flux:badge color="zinc">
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
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">

        @foreach ([['Dispositivos', $site->devices_count, 'server'], ['Cámaras', $site->cameras_count, 'video-camera'], ['Gateways', $site->gateways_count, 'globe-alt'], ['Usuarios asignados', $site->users_count, 'users']] as [$label, $count, $icon])
            <div
                class="rounded-xl border border-zinc-200
                        bg-white p-5
                        dark:border-zinc-700 dark:bg-zinc-900">

                <div class="flex items-center justify-between gap-2">

                    <flux:text>
                        {{ $label }}
                    </flux:text>

                    <flux:icon :name="$icon" class="size-5 shrink-0 text-blue-500" />

                </div>

                <div class="mt-3 text-3xl font-semibold">
                    {{ $count }}
                </div>

            </div>
        @endforeach

    </div>

    {{-- Información general --}}
    <div
        class="rounded-xl border border-zinc-200
                bg-white p-5
                dark:border-zinc-700 dark:bg-zinc-900">

        <flux:heading size="lg">
            Información general
        </flux:heading>

        <flux:separator class="my-4" />

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

            <div>
                <flux:text>Propietario</flux:text>

                <div class="mt-1 font-medium">
                    {{ $site->owner?->name ?? 'Sin propietario' }}
                </div>

                <flux:text>
                    {{ $site->owner?->email }}
                </flux:text>
            </div>

            <div>
                <flux:text>Dirección</flux:text>

                <div class="mt-1 font-medium">
                    {{ $site->address ?: 'Sin dirección' }}
                </div>
            </div>

            <div>
                <flux:text>Ciudad</flux:text>

                <div class="mt-1 font-medium">
                    {{ $site->city ?: 'Sin especificar' }}
                </div>
            </div>

            <div>
                <flux:text>Provincia</flux:text>

                <div class="mt-1 font-medium">
                    {{ $site->province ?: 'Sin especificar' }}
                </div>
            </div>

            <div>
                <flux:text>País</flux:text>

                {{ match ($site->country) {
                    'AR' => 'Argentina',
                    'UY' => 'Uruguay',
                    default => $site->country,
                } }}
            </div>

            <div>
                <flux:text>Zona horaria</flux:text>

                <div class="mt-1 font-medium">
                    {{ $site->timezone }}
                </div>
            </div>

            <div class="sm:col-span-2">

                <flux:text>Descripción</flux:text>

                <div class="mt-1 whitespace-pre-line">
                    {{ $site->description ?: 'Sin descripción' }}
                </div>

            </div>

        </div>

    </div>

    {{-- Dispositivos --}}
    <livewire:sites.devices :site="$site" :key="'site-devices-' . $site->id" @devices-updated="$refresh" />
</div>
