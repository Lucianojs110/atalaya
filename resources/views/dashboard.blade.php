<x-layouts.app>

    <div class="space-y-6">

        {{-- Encabezado --}}
        <div>

            <flux:heading size="xl">
                Vista general
            </flux:heading>

            <flux:text class="mt-1">
                Bienvenido, {{ auth()->user()->name }}.
                Este es el estado de tu plataforma de seguridad.
            </flux:text>

        </div>

        {{-- Indicadores --}}
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">

            @php
                $stats = [
                    [
                        'label' => 'Cámaras',
                        'value' => 0,
                        'icon' => 'video-camera',
                        'color' => 'text-blue-500',
                    ],
                    [
                        'label' => 'En línea',
                        'value' => 0,
                        'icon' => 'wifi',
                        'color' => 'text-emerald-500',
                    ],
                    [
                        'label' => 'Desconectadas',
                        'value' => 0,
                        'icon' => 'exclamation-circle',
                        'color' => 'text-red-500',
                    ],
                    [
                        'label' => 'Eventos de hoy',
                        'value' => 0,
                        'icon' => 'bell',
                        'color' => 'text-amber-500',
                    ],
                ];
            @endphp

            @foreach ($stats as $stat)
                <div
                    class="rounded-xl border border-slate-200
                            bg-white p-5 dark:border-zinc-700
                            dark:bg-zinc-800">

                    <div class="flex items-center justify-between gap-2">

                        <flux:text>
                            {{ $stat['label'] }}
                        </flux:text>

                        <flux:icon :name="$stat['icon']" class="size-5 {{ $stat['color'] }}" />

                    </div>

                    <div class="mt-3 text-3xl font-semibold">
                        {{ $stat['value'] }}
                    </div>

                </div>
            @endforeach

        </div>

        {{-- Cámaras --}}
        <section
            class="rounded-xl border border-slate-200
                        bg-white p-5 dark:border-zinc-700
                        dark:bg-zinc-800">

            <div class="mb-5 flex items-center justify-between">

                <div>

                    <flux:heading size="lg">
                        Cámaras en vivo
                    </flux:heading>

                    <flux:text>
                        Visualización de tus instalaciones.
                    </flux:text>

                </div>

            </div>

            <div
                class="flex min-h-64 flex-col items-center
                        justify-center rounded-xl border
                        border-dashed border-slate-300
                        dark:border-zinc-600">

                <flux:icon.video-camera-slash class="mb-4 size-12 text-zinc-400" />

                <flux:heading>
                    No hay cámaras registradas
                </flux:heading>

                <flux:text class="mt-1 text-center">
                    Las cámaras aparecerán cuando agregues
                    tu primera instalación.
                </flux:text>

            </div>

        </section>

        {{-- Eventos --}}
        <section
            class="rounded-xl border border-slate-200
                        bg-white p-5 dark:border-zinc-700
                        dark:bg-zinc-800">

            <flux:heading size="lg">
                Últimos eventos
            </flux:heading>

            <div class="py-10 text-center">

                <flux:icon.bell class="mx-auto mb-3 size-8 text-zinc-400" />

                <flux:text>
                    No hay eventos registrados.
                </flux:text>

            </div>

        </section>

    </div>

</x-layouts.app>
