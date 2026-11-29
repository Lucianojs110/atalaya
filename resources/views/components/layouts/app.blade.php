<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Atalaya') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @fluxAppearance
</head>

<body class="min-h-screen bg-slate-50 text-slate-900
             antialiased dark:bg-zinc-900 dark:text-white">

    {{-- Sidebar --}}
    <flux:sidebar sticky stashable
        class="border-e border-slate-200 bg-white
               dark:border-zinc-700 dark:bg-zinc-950">

        <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

        {{-- Marca --}}
        <a href="{{ route('dashboard') }}" class="mb-6 flex items-center gap-3">

            <div class="flex size-10 items-center
                        justify-center rounded-xl bg-[#06213B]">

                <flux:icon.shield-check class="size-6 text-white" />

            </div>

            <div>

                <div class="text-xl font-bold
                            text-[#06213B] dark:text-white">
                    Atalaya
                </div>

                <div
                    class="text-[9px] font-semibold
                            uppercase tracking-widest text-blue-500">
                    Seguridad en la nube
                </div>

            </div>

        </a>

        {{-- Navegación --}}
        <flux:navlist variant="outline">

            <flux:navlist.group heading="Plataforma">

                <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')">

                    Inicio

                </flux:navlist.item>

                <flux:navlist.item icon="video-camera" :href="route('cameras.index')"
                    :current="request()->routeIs('cameras.*')" wire:navigate>

                    Cámaras

                </flux:navlist.item>

                <flux:navlist.item icon="server" href="#">
                    Dispositivos
                </flux:navlist.item>

                <flux:navlist.item icon="building-office" :href="route('sites.index')"
                    :current="request()->routeIs('sites.*')">

                    Instalaciones

                </flux:navlist.item>

                <flux:navlist.item icon="bell" href="#">
                    Eventos
                </flux:navlist.item>

                <flux:navlist.item icon="film" href="#">
                    Grabaciones
                </flux:navlist.item>

            </flux:navlist.group>

            {{-- Administración --}}
            @role('super_admin')
                <flux:navlist.group heading="Administración">

                    <flux:navlist.item icon="users" href="#">
                        Usuarios
                    </flux:navlist.item>

                    <flux:navlist.item icon="wrench-screwdriver" href="#">
                        Instaladores
                    </flux:navlist.item>

                    <flux:navlist.item icon="building-office-2" href="#">
                        Clientes
                    </flux:navlist.item>

                    <flux:navlist.item icon="cog-6-tooth" href="#">
                        Configuración
                    </flux:navlist.item>

                </flux:navlist.group>
            @endrole

        </flux:navlist>

        <flux:spacer />

        {{-- Usuario --}}
        <flux:dropdown position="top" align="start">

            <flux:profile :name="auth()->user()->name"
                :initials="str(auth()->user()->name)->substr(0, 2)->upper()->toString()" />

            <flux:menu>

                <flux:menu.item icon="user">
                    {{ auth()->user()->email }}
                </flux:menu.item>

                <flux:menu.separator />

                <form method="POST" action="{{ route('logout') }}">

                    @csrf

                    <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">

                        Cerrar sesión

                    </flux:menu.item>

                </form>

            </flux:menu>

        </flux:dropdown>

    </flux:sidebar>

    {{-- Cabecera --}}
    <flux:header class="border-b border-slate-200 bg-white
               dark:border-zinc-700 dark:bg-zinc-950">

        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <span class="text-sm font-medium">
            Panel de control
        </span>

        <flux:spacer />

        {{-- Selector de apariencia --}}
        <flux:radio.group x-data x-model="$flux.appearance" variant="segmented" size="sm">

            <flux:radio value="light" icon="sun" aria-label="Modo claro" title="Modo claro" />

            <flux:radio value="dark" icon="moon" aria-label="Modo oscuro" title="Modo oscuro" />

            <flux:radio value="system" icon="computer-desktop" aria-label="Apariencia del sistema"
                title="Apariencia del sistema" />

        </flux:radio.group>

        {{-- Notificaciones --}}
        <flux:button variant="ghost" icon="bell" aria-label="Notificaciones" />

    </flux:header>

    {{-- Contenido principal --}}
    <flux:main>

        {{ $slot }}

    </flux:main>

    @fluxScripts

</body>

</html>
