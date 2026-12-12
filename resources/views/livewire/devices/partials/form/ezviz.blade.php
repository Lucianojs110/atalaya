<div class="space-y-4">

    {{-- INFORMACIÓN EZVIZ --}}

    <div
        class="flex items-start gap-3 rounded-lg
                border border-blue-200 bg-blue-50 p-3
                dark:border-blue-900 dark:bg-blue-950/50">

        <flux:icon.cloud class="mt-0.5 size-5 shrink-0 text-blue-500" />

        <div class="space-y-1">

            <div class="text-sm font-medium text-blue-700 dark:text-blue-400">
                Conexión EZVIZ Cloud
            </div>

            <div class="text-xs text-blue-600 dark:text-blue-300">
                Importá cámaras desde tu cuenta EZVIZ sin configurar
                una VPN, una dirección IP pública ni abrir puertos
                en el router.
            </div>

        </div>

    </div>

    {{-- EDITAR DISPOSITIVO EXISTENTE --}}

    @if ($deviceId)

        <div
            class="space-y-3 rounded-lg border border-zinc-200
                    bg-zinc-50 p-4
                    dark:border-zinc-700 dark:bg-zinc-800/50">

            <div>

                <flux:text class="text-xs">
                    Cuenta EZVIZ
                </flux:text>

                <div class="text-sm font-medium">

                    {{ $this->cloudAccounts->firstWhere('id', $cloudAccountId)?->name ?? 'Cuenta vinculada' }}

                </div>

            </div>

            <div>

                <flux:text class="text-xs">
                    Número de serie
                </flux:text>

                <div class="font-mono text-sm">
                    {{ $serialNumber }}
                </div>

            </div>

            <div>

                <flux:text class="text-xs">
                    Canales
                </flux:text>

                <div class="text-sm font-medium">
                    {{ $channelsCount }}
                </div>

            </div>

        </div>
    @else
        {{-- CUENTA EZVIZ --}}

        <div class="space-y-4 rounded-xl border border-zinc-200
                    p-4 dark:border-zinc-700">

            <div class="flex flex-wrap items-center justify-between gap-2">

                <flux:heading>
                    Cuenta EZVIZ
                </flux:heading>

                <flux:button type="button" size="sm" variant="ghost"
                    :icon="$newCloudAccount ? 'arrow-left' : 'plus'" wire:click="toggleNewCloudAccount"
                    wire:loading.attr="disabled">

                    {{ $newCloudAccount ? 'Usar cuenta existente' : 'Nueva cuenta' }}

                </flux:button>

            </div>

            {{-- NUEVA CUENTA --}}

            @if ($newCloudAccount)

                <flux:input label="Nombre de la cuenta" placeholder="Ej. Cuenta principal" wire:model="cloudAccountName"
                    :disabled="in_array($ezvizAuthStep, ['captcha_required', 'verification_required'])" />

                <flux:input label="Usuario EZVIZ" placeholder="Correo electrónico o usuario" autocomplete="off"
                    wire:model="cloudUsername"
                    :disabled="in_array($ezvizAuthStep, ['captcha_required', 'verification_required'])" />

                @if (!in_array($ezvizAuthStep, ['captcha_required', 'verification_required']))
                    <flux:input type="password" label="Contraseña EZVIZ" autocomplete="new-password"
                        wire:model="cloudPassword" viewable />
                @endif

                <flux:text class="text-xs">
                    La cuenta se guardará después de completar
                    correctamente la autenticación.
                </flux:text>
            @else
                {{-- CUENTAS EXISTENTES --}}

                <flux:select label="Seleccionar cuenta" wire:model.live="cloudAccountId"
                    :disabled="in_array($ezvizAuthStep, ['captcha_required', 'verification_required'])">

                    <flux:select.option value="">
                        Seleccionar cuenta EZVIZ
                    </flux:select.option>

                    @foreach ($this->cloudAccounts as $account)
                        <flux:select.option value="{{ $account->id }}">
                            {{ $account->name }}
                        </flux:select.option>
                    @endforeach

                </flux:select>

                @if ($this->cloudAccounts->isEmpty())
                    <flux:text class="text-xs">
                        Todavía no hay cuentas EZVIZ registradas.
                        Agregá una nueva.
                    </flux:text>
                @endif

            @endif

            @if ($newCloudAccount)
                <flux:error name="cloudAccountId" />
            @endif

            {{-- AUTENTICACIÓN INICIAL --}}

            @if ($ezvizAuthStep === 'idle')
                <flux:button type="button" variant="primary" icon="magnifying-glass" class="w-full"
                    wire:click="loadEzvizDevices" wire:loading.attr="disabled"
                    :disabled="!$newCloudAccount && !$cloudAccountId">

                    <span wire:loading.remove wire:target="loadEzvizDevices">

                        {{ $newCloudAccount ? 'Iniciar sesión en EZVIZ' : 'Consultar dispositivos' }}

                    </span>

                    <span wire:loading wire:target="loadEzvizDevices">
                        Conectando con EZVIZ...
                    </span>

                </flux:button>
            @endif

            {{-- CAPTCHA --}}

            @if ($ezvizAuthStep === 'captcha_required')

                <div
                    class="space-y-4 rounded-lg border border-amber-200
                            bg-amber-50 p-4
                            dark:border-amber-900 dark:bg-amber-950/30">

                    <flux:heading>
                        Verificación de seguridad
                    </flux:heading>

                    <flux:text class="text-xs">
                        EZVIZ solicita completar un CAPTCHA
                        para continuar con la autenticación.
                    </flux:text>

                    @if ($ezvizCaptchaImage)
                        <div class="flex justify-center rounded-lg bg-white p-4">

                            <img src="{{ $ezvizCaptchaImage }}" alt="CAPTCHA de EZVIZ"
                                class="max-h-32 max-w-full object-contain" />

                        </div>
                    @endif

                    <flux:input label="Código de la imagen" placeholder="Ingresá el código"
                        wire:model="ezvizCaptchaCode" autocomplete="off" />

                    <div class="flex flex-wrap justify-end gap-2">

                        <flux:button type="button" variant="ghost" wire:click="cancelEzvizAuthentication"
                            wire:loading.attr="disabled">

                            Cancelar

                        </flux:button>

                        <flux:button type="button" variant="primary" wire:click="submitEzvizCaptcha"
                            wire:loading.attr="disabled">

                            <span wire:loading.remove wire:target="submitEzvizCaptcha">
                                Verificar CAPTCHA
                            </span>

                            <span wire:loading wire:target="submitEzvizCaptcha">
                                Verificando...
                            </span>

                        </flux:button>

                    </div>

                </div>

            @endif

            {{-- CÓDIGO DE VERIFICACIÓN --}}

            {{-- CÓDIGO DE VERIFICACIÓN --}}

            @if ($ezvizAuthStep === 'verification_required')

                <div
                    class="space-y-4 rounded-lg border border-blue-200
                bg-blue-50 p-4
                dark:border-blue-900 dark:bg-blue-950/30">

                    @if ($ezvizVerificationType === 'terminal_bind')
                        <div class="flex items-center gap-2">

                            <flux:icon.shield-check class="size-5 shrink-0 text-blue-500" />

                            <flux:heading>
                                Vincular terminal EZVIZ
                            </flux:heading>

                        </div>

                        <flux:text class="text-xs">
                            Las credenciales son correctas, pero EZVIZ requiere
                            autorizar este terminal para acceder a las cámaras.
                        </flux:text>

                        <flux:text class="text-xs">
                            Ingresá el código de vinculación enviado por EZVIZ
                            al medio asociado a tu cuenta.
                        </flux:text>

                        <div
                            class="flex items-center justify-between
                        rounded-lg bg-white/60 p-3
                        dark:bg-zinc-900/50">

                            <flux:text class="text-xs">
                                Estado del terminal
                            </flux:text>

                            <flux:badge color="amber" size="sm">
                                Pendiente de vinculación
                            </flux:badge>

                        </div>
                    @else
                        <flux:heading>
                            Verificación de inicio de sesión
                        </flux:heading>

                        <flux:text class="text-xs">
                            EZVIZ solicitó una verificación adicional
                            para iniciar sesión.
                            Ingresá el código recibido por el medio
                            asociado a tu cuenta.
                        </flux:text>
                    @endif

                    <flux:input
                        :label="$ezvizVerificationType === 'terminal_bind'
                            ?
                            'Código de vinculación' :
                            'Código de verificación'"
                        placeholder="Ingresá el código" wire:model="ezvizVerificationCode" autocomplete="one-time-code"
                        inputmode="numeric" maxlength="8" />

                    <div class="flex flex-wrap justify-end gap-2">

                        <flux:button type="button" variant="ghost" wire:click="cancelEzvizAuthentication"
                            wire:loading.attr="disabled">

                            Cancelar

                        </flux:button>

                        <flux:button type="button" variant="primary" wire:click="verifyEzvizCode"
                            wire:loading.attr="disabled">

                            <span wire:loading.remove wire:target="verifyEzvizCode">

                                {{ $ezvizVerificationType === 'terminal_bind' ? 'Vincular terminal' : 'Confirmar código' }}

                            </span>

                            <span wire:loading wire:target="verifyEzvizCode">

                                Verificando...

                            </span>

                        </flux:button>

                    </div>

                </div>

            @endif

            {{-- REAUTENTICACIÓN --}}

            @if ($ezvizAuthStep === 'reauth_required')
                <div
                    class="space-y-3 rounded-lg border border-amber-200
                            bg-amber-50 p-4
                            dark:border-amber-900 dark:bg-amber-950/30">

                    <flux:text class="text-sm">
                        No se pudo consultar la cuenta.
                        Podés intentar iniciar sesión nuevamente.
                    </flux:text>

                    <flux:button type="button" variant="primary" class="w-full" wire:click="loginEzviz"
                        wire:loading.attr="disabled">

                        <span wire:loading.remove wire:target="loginEzviz">
                            Autenticar nuevamente
                        </span>

                        <span wire:loading wire:target="loginEzviz">
                            Autenticando...
                        </span>

                    </flux:button>

                </div>
            @endif

            {{-- CUENTA AUTENTICADA --}}

            @if ($ezvizAuthStep === 'authenticated')

                <div
                    class="flex items-center gap-2 rounded-lg
                            border border-green-200 bg-green-50 p-3
                            dark:border-green-900 dark:bg-green-950/30">

                    <flux:icon.check-circle class="size-5 shrink-0 text-green-500" />

                    <div class="space-y-1">

                        <div class="text-sm font-medium text-green-700 dark:text-green-400">
                            Cuenta EZVIZ autenticada
                        </div>

                        @if ($ezvizTerminalStatus === 'Bind')
                            <div class="text-xs text-green-600 dark:text-green-400">
                                Terminal vinculado correctamente.
                            </div>
                        @endif

                    </div>

                </div>

                <flux:button type="button" size="sm" icon="arrow-path" class="w-full"
                    wire:click="loadEzvizDevices" wire:loading.attr="disabled">

                    Actualizar dispositivos

                </flux:button>

                @if (!$newCloudAccount && $cloudAccountId)

                    <flux:button
                        type="button"
                        size="sm"
                        icon="key"
                        class="w-full"
                        wire:click="loginEzviz"
                        wire:loading.attr="disabled">

                        <span wire:loading.remove wire:target="loginEzviz">
                            Reautenticar cuenta
                        </span>

                        <span wire:loading wire:target="loginEzviz">
                            Autenticando...
                        </span>

                    </flux:button>

                @endif

                {{-- DISPOSITIVOS DISPONIBLES --}}

                @if (count($cloudDevices) > 0)

                    <flux:separator />

                    <div class="flex items-center gap-2">

                        <flux:icon.check-circle class="size-5 text-green-500" />

                        <span class="text-sm font-medium text-green-600 dark:text-green-400">

                            {{ count($cloudDevices) }}
                            dispositivos encontrados

                        </span>

                    </div>

                    <flux:select label="Seleccionar dispositivo" wire:model="serialNumber"
                        wire:change="selectEzvizDevice">

                        <flux:select.option value="">
                            Seleccionar dispositivo
                        </flux:select.option>

                        @foreach ($cloudDevices as $cloudDevice)
                            <flux:select.option value="{{ $cloudDevice['serial'] }}">

                                {{ $cloudDevice['name'] ?? null ?: $cloudDevice['serial'] }}

                                ({{ $cloudDevice['channels_count'] ?? count($cloudDevice['channels'] ?? []) }} canales)
                            </flux:select.option>
                        @endforeach

                    </flux:select>

                    @if ($serialNumber)
                        <div
                            class="flex flex-wrap items-center justify-between
                                    gap-2 rounded-lg bg-zinc-100 p-3
                                    dark:bg-zinc-800">

                            <flux:text class="text-xs">
                                Número de serie
                            </flux:text>

                            <span class="font-mono text-sm">
                                {{ $serialNumber }}
                            </span>

                        </div>
                    @endif

                @endif

                {{-- CANALES DISPONIBLES --}}

                @if (count($cloudChannels) > 0)

                    <flux:separator />

                    <div class="flex flex-wrap items-center justify-between gap-2">

                        <div>

                            <flux:heading>
                                Cámaras disponibles
                            </flux:heading>

                            <flux:text class="text-xs">

                                {{ count($selectedChannels) }}
                                de {{ count($cloudChannels) }}
                                seleccionadas

                            </flux:text>

                        </div>

                        <div class="flex items-center gap-1">

                            <flux:button type="button" size="xs" variant="ghost"
                                wire:click="selectAllEzvizChannels">

                                Todas

                            </flux:button>

                            <flux:button type="button" size="xs" variant="ghost"
                                wire:click="clearEzvizChannels">

                                Ninguna

                            </flux:button>

                        </div>

                    </div>

                    <div class="max-h-64 space-y-2 overflow-y-auto pr-1">

                        @foreach ($cloudChannels as $channel)
                            <label wire:key="ezviz-channel-{{ $serialNumber }}-{{ $channel['channel'] }}"
                                class="flex cursor-pointer items-center gap-3
                                       rounded-lg border border-zinc-200 p-3
                                       transition hover:bg-zinc-50
                                       dark:border-zinc-700 dark:hover:bg-zinc-800">

                                <input type="checkbox" wire:model.live="selectedChannels"
                                    value="{{ $channel['channel'] }}"
                                    class="size-4 rounded border-zinc-300
                                           text-blue-600 focus:ring-blue-500
                                           dark:border-zinc-600 dark:bg-zinc-800" />

                                <div
                                    class="flex size-9 shrink-0 items-center
                                            justify-center rounded-lg
                                            bg-zinc-100 dark:bg-zinc-800">

                                    <flux:icon.server class="size-5 text-zinc-500" />

                                </div>

                                <div class="min-w-0 flex-1">

                                    <div class="truncate text-sm font-medium">

                                        {{ $channel['name'] ?? null ?: 'Canal ' . $channel['channel'] }}

                                    </div>

                                    <flux:text class="text-xs">
                                        Canal {{ $channel['channel'] }}
                                    </flux:text>

                                </div>

                                <flux:badge size="sm" color="zinc">

                                    CH {{ $channel['channel'] }}

                                </flux:badge>

                            </label>
                        @endforeach

                    </div>

                    {{-- RESUMEN DE IMPORTACIÓN --}}

                    <div
                        class="rounded-lg border border-zinc-200
                                bg-zinc-50 p-3
                                dark:border-zinc-700 dark:bg-zinc-800/50">

                        <div
                            class="grid grid-cols-3 divide-x
                                    divide-zinc-200 text-center
                                    dark:divide-zinc-700">

                            <div class="px-2">

                                <div class="text-lg font-semibold">
                                    1
                                </div>

                                <flux:text class="text-xs">
                                    Dispositivo
                                </flux:text>

                            </div>

                            <div class="px-2">

                                <div class="text-lg font-semibold">
                                    {{ count($selectedChannels) }}
                                </div>

                                <flux:text class="text-xs">
                                    Cámaras
                                </flux:text>

                            </div>

                            <div class="px-2">

                                <div class="text-lg font-semibold">
                                    {{ count($selectedChannels) * 2 }}
                                </div>

                                <flux:text class="text-xs">
                                    Streams
                                </flux:text>

                            </div>

                        </div>

                    </div>

                    <flux:text class="text-xs">
                        Se configurará un stream principal para grabación
                        y uno secundario para visualización en vivo.
                    </flux:text>

                @endif

                <flux:error name="selectedChannels" />

                <flux:error name="selectedChannels.*" />

            @endif

        </div>

    @endif

</div>
