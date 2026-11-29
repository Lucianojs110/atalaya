<x-layouts.guest>

    <div class="w-full max-w-[440px] px-4">

        {{-- Logo --}}
        <div class="mb-8 flex justify-center">

            <img src="{{ asset('images/logo.png') }}" alt="Atalaya - Seguridad en la nube"
                class="h-auto w-[310px] max-w-full">

        </div>

        {{-- Tarjeta de acceso --}}
        <div
            class="overflow-hidden rounded-2xl border border-slate-200
                    bg-white shadow-[0_8px_40px_rgba(6,33,59,0.08)]">

            {{-- Detalle de marca --}}
            <div class="h-1 bg-gradient-to-r
                        from-[#06213B] via-[#1264AD] to-[#00A9F4]">
            </div>

            <div class="p-7 sm:p-9">

                {{-- Encabezado --}}
                <div class="mb-8">

                    <h1 class="text-2xl font-bold tracking-tight
                               text-[#06213B]">
                        Bienvenido
                    </h1>

                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                        Ingresá a tu plataforma de seguridad
                        y monitoreo.
                    </p>

                </div>

                @if (session('status'))
                    <div
                        class="mb-5 rounded-lg border border-green-200
                                bg-green-50 p-3 text-sm text-green-800">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="space-y-5">

                    @csrf

                    {{-- Correo electrónico --}}
                    <div>

                        <label for="email"
                            class="mb-2 block text-sm font-semibold
                                      text-slate-700">
                            Correo electrónico
                        </label>

                        <div class="relative">

                            <flux:icon.envelope
                                class="pointer-events-none absolute
                                       left-4 top-1/2 size-5
                                       -translate-y-1/2 text-slate-400" />

                            <input id="email" name="email" type="email" value="{{ old('email') }}"
                                placeholder="correo@ejemplo.com" autocomplete="username" required autofocus
                                class="h-12 w-full rounded-lg border
                                       border-slate-300 bg-white
                                       pl-12 pr-4 text-sm text-slate-900
                                       placeholder:text-slate-400
                                       outline-none transition
                                       focus:border-[#1264AD]
                                       focus:ring-4 focus:ring-blue-500/10">

                        </div>

                        @error('email')
                            <p class="mt-2 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Contraseña --}}
                    <div x-data="{ showPassword: false }">

                        <label for="password"
                            class="mb-2 block text-sm font-semibold
                                      text-slate-700">
                            Contraseña
                        </label>

                        <div class="relative">

                            <flux:icon.lock-closed
                                class="pointer-events-none absolute
                                       left-4 top-1/2 size-5
                                       -translate-y-1/2 text-slate-400" />

                            <input id="password" name="password" :type="showPassword ? 'text' : 'password'"
                                placeholder="Ingresá tu contraseña" autocomplete="current-password" required
                                class="h-12 w-full rounded-lg border
                                       border-slate-300 bg-white
                                       pl-12 pr-12 text-sm text-slate-900
                                       placeholder:text-slate-400
                                       outline-none transition
                                       focus:border-[#1264AD]
                                       focus:ring-4 focus:ring-blue-500/10">

                            <button type="button" @click="showPassword = !showPassword"
                                :aria-label="showPassword
                                    ?
                                    'Ocultar contraseña' :
                                    'Mostrar contraseña'"
                                :aria-pressed="showPassword"
                                class="absolute right-4 top-1/2
                                       -translate-y-1/2 text-slate-500
                                       transition hover:text-[#06213B]">

                                <span x-show="!showPassword">
                                    <flux:icon.eye class="size-5" />
                                </span>

                                <span x-show="showPassword" style="display: none;">
                                    <flux:icon.eye-slash class="size-5" />
                                </span>

                            </button>

                        </div>

                        @error('password')
                            <p class="mt-2 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                    </div>

                    {{-- Recordar sesión --}}
                    <div class="flex flex-wrap items-center
                                justify-between gap-3">

                        <label class="flex cursor-pointer items-center gap-2">

                            <input type="checkbox" name="remember" value="1" @checked(old('remember'))
                                class="size-4 rounded border-slate-300
                                       accent-[#1264AD]">

                            <span class="text-sm text-slate-600">
                                Recordar mi sesión
                            </span>

                        </label>

                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}"
                                class="text-sm font-medium text-[#1264AD]
                                      hover:underline">

                                ¿Olvidaste tu contraseña?

                            </a>
                        @endif

                    </div>

                    {{-- Botón --}}
                    <button type="submit"
                        class="flex h-12 w-full items-center
                               justify-center gap-2 rounded-lg
                               bg-[#06213B] px-4 text-sm
                               font-semibold text-white
                               shadow-sm transition
                               hover:bg-[#10395C]
                               active:scale-[0.99]
                               focus-visible:outline-2
                               focus-visible:outline-offset-2
                               focus-visible:outline-blue-600">

                        Iniciar sesión

                        <flux:icon.arrow-right class="size-4" />

                    </button>

                </form>

            </div>

            {{-- Indicador de seguridad --}}
            <div
                class="flex items-center justify-center gap-2
                        border-t border-slate-100 bg-slate-50
                        px-4 py-4">

                <flux:icon.shield-check class="size-4 text-[#1264AD]" />

                <span class="text-xs font-medium text-slate-600">
                    Acceso protegido a tu plataforma
                </span>

            </div>

        </div>

        {{-- Footer --}}
        <div class="mt-8 text-center">

            <p class="text-xs font-medium text-slate-500">
                &copy; {{ date('Y') }} Atalaya
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Todos los derechos reservados.
            </p>

        </div>

    </div>

</x-layouts.guest>
