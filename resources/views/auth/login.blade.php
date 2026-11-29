<x-layouts.guest>

    <div class="w-full max-w-md">

        {{-- Marca --}}
        <div class="mb-8 text-center">

            <div
                class="mx-auto mb-4 flex size-16 items-center
                        justify-center rounded-2xl bg-[#06213B]">

                <flux:icon.shield-check class="size-9 text-white" />

            </div>

            <h1 class="text-4xl font-bold tracking-tight text-[#06213B]">
                Atalaya
            </h1>

            <p class="mt-1 text-xs font-semibold uppercase
                      tracking-[0.25em] text-blue-600">
                Seguridad en la nube
            </p>

        </div>

        {{-- Login --}}
        <div class="rounded-2xl border border-slate-200
                    bg-white p-8 shadow-sm">

            <div class="mb-6">

                <h2 class="text-xl font-semibold text-slate-900">
                    Iniciar sesión
                </h2>

                <p class="mt-1 text-sm text-slate-500">
                    Ingresá a tu plataforma de seguridad.
                </p>

            </div>

            <form method="POST" action="{{ route('login') }}" class="space-y-5">

                @csrf

                <flux:input name="email" type="email" label="Correo electrónico" placeholder="correo@ejemplo.com"
                    :value="old('email')" autocomplete="username" required autofocus />

                <flux:input name="password" type="password" label="Contraseña" placeholder="Ingresá tu contraseña"
                    autocomplete="current-password" required viewable />

                <flux:checkbox name="remember" value="1" label="Recordar mi sesión" />

                <button type="submit"
                    class="flex w-full items-center justify-center
                           rounded-lg bg-[#06213B] px-4 py-3
                           text-sm font-semibold text-white
                           transition hover:bg-[#10395C]
                           focus-visible:outline-2
                           focus-visible:outline-offset-2
                           focus-visible:outline-blue-600">

                    Iniciar sesión

                </button>

            </form>

        </div>

        <p class="mt-8 text-center text-xs text-slate-400">
            &copy; {{ date('Y') }} Atalaya.
            Todos los derechos reservados.
        </p>

    </div>

</x-layouts.guest>
