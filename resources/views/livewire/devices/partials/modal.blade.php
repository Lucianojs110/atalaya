<flux:modal wire:model.self="showModal" class="w-full md:min-w-[650px] md:max-w-[750px]">

    <form wire:submit="save" class="space-y-5">

        @php
            $isHikConnect = $brand === 'hikvision' && $connectionType === 'p2p';

            $isDahuaP2p = $brand === 'dahua' && $connectionType === 'p2p';

            $isAutoRegister = $brand === 'dahua' && $connectionType === 'auto_register';

            $isEzviz = $brand === 'ezviz' && $connectionType === 'p2p';

            $isCloudConnection = $isHikConnect || $isEzviz;

            $editingHikConnect = $deviceId && $isHikConnect;

            $editingCloudConnection = $deviceId && $isCloudConnection;

            $requiresCredentials = $isDahuaP2p || $isAutoRegister;
        @endphp

        {{-- CABECERA --}}

        <div>
            <flux:heading size="lg">
                {{ $deviceId ? 'Editar dispositivo' : 'Agregar dispositivo' }}
            </flux:heading>

            <flux:subheading>
                Configurá los datos del equipo y su conexión.
            </flux:subheading>
        </div>

        <flux:separator />

        {{-- INFORMACIÓN GENERAL --}}

        <div class="space-y-4">

            <flux:heading>
                Información general
            </flux:heading>

            <flux:input label="Nombre del dispositivo" placeholder="Ej. DVR entrada principal" wire:model="name" />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                <flux:select label="Tipo de dispositivo" wire:model.live="type" :disabled="$editingCloudConnection">

                    <flux:select.option value="ip_camera">
                        Cámara IP
                    </flux:select.option>

                    <flux:select.option value="dvr">
                        DVR
                    </flux:select.option>

                    <flux:select.option value="nvr">
                        NVR
                    </flux:select.option>

                </flux:select>

                <flux:select label="Fabricante" wire:model.live="brand" :disabled="$editingCloudConnection">

                    <flux:select.option value="hikvision">
                        Hikvision
                    </flux:select.option>

                    <flux:select.option value="dahua">
                        Dahua
                    </flux:select.option>

                    <flux:select.option value="ezviz">
                        EZVIZ
                    </flux:select.option>

                    <flux:select.option value="generic">
                        Genérico / Otro
                    </flux:select.option>

                </flux:select>

                <flux:input label="Modelo" placeholder="Opcional" wire:model="model" />

                <flux:input type="number" label="Cantidad de canales" min="1" max="256"
                    wire:model="channelsCount" :disabled="$type === 'ip_camera' || $isCloudConnection" />

            </div>

            @if ($connectionType !== 'p2p')
                <flux:input label="Número de serie" placeholder="Opcional" wire:model="serialNumber" />
            @endif

        </div>

        <flux:separator />

        {{-- CONFIGURACIÓN DE CONEXIÓN --}}

        <div class="space-y-4">

            <flux:heading>
                Configuración de conexión
            </flux:heading>

            <flux:select label="Tipo de conexión" wire:model.live="connectionType" :disabled="$editingCloudConnection">

                <flux:select.option value="vpn">
                    VPN
                </flux:select.option>

                <flux:select.option value="direct">
                    Conexión directa
                </flux:select.option>

                @if ($brand === 'dahua' || (in_array($brand, ['hikvision', 'ezviz'], true) && auth()->user()->isSuperAdmin()))
                    <flux:select.option value="p2p">
                        P2P Cloud
                    </flux:select.option>
                @endif

                @if ($brand === 'dahua')
                    <flux:select.option value="auto_register">
                        Registro activo
                    </flux:select.option>
                @endif

            </flux:select>

            {{-- HIK-CONNECT --}}

            @if ($isHikConnect)

                <div class="space-y-4">

                    {{-- INFORMACIÓN --}}

                    <div
                        class="flex items-start gap-3 rounded-lg
                                border border-blue-200 bg-blue-50 p-3
                                dark:border-blue-900 dark:bg-blue-950/50">

                        <flux:icon.cloud class="mt-0.5 size-5 shrink-0 text-blue-500" />

                        <div class="space-y-1">

                            <div
                                class="text-sm font-medium
                                        text-blue-700 dark:text-blue-400">

                                Conexión Hik-Connect

                            </div>

                            <div
                                class="text-xs text-blue-600
                                        dark:text-blue-300">

                                Importá dispositivos desde tu cuenta
                                Hik-Connect sin configurar una dirección
                                IP pública ni abrir puertos en el router.

                            </div>

                        </div>

                    </div>

                    {{-- EDICIÓN DE EQUIPO EXISTENTE --}}

                    @if ($deviceId)

                        <div
                            class="rounded-lg border border-zinc-200
                                    bg-zinc-50 p-4
                                    dark:border-zinc-700 dark:bg-zinc-800/50">

                            <div class="space-y-3">

                                <div>

                                    <flux:text class="text-xs">
                                        Cuenta Hik-Connect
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

                        </div>

                        {{-- IMPORTAR NUEVO EQUIPO --}}
                    @else
                        <div
                            class="space-y-4 rounded-xl
                                    border border-zinc-200 p-4
                                    dark:border-zinc-700">

                            {{-- SELECCIÓN DE CUENTA --}}

                            <div
                                class="flex flex-wrap items-center
                                        justify-between gap-2">

                                <flux:heading>
                                    Cuenta Hik-Connect
                                </flux:heading>

                                <flux:button type="button" size="sm" variant="ghost"
                                    :icon="$newCloudAccount ? 'arrow-left' : 'plus'" wire:click="toggleNewCloudAccount">

                                    {{ $newCloudAccount ? 'Usar cuenta existente' : 'Nueva cuenta' }}

                                </flux:button>

                            </div>

                            @if ($newCloudAccount)

                                <flux:input label="Nombre de la cuenta" placeholder="Ej. Cuenta principal"
                                    wire:model="cloudAccountName" />

                                <flux:input label="Usuario Hik-Connect" placeholder="Correo o usuario"
                                    autocomplete="off" wire:model="cloudUsername" />

                                <flux:input type="password" label="Contraseña Hik-Connect" autocomplete="new-password"
                                    wire:model="cloudPassword" viewable />

                                <flux:text class="text-xs">

                                    La cuenta se guardará después de
                                    verificar sus credenciales y podrá
                                    reutilizarse para otros dispositivos.

                                </flux:text>
                            @else
                                <flux:select label="Seleccionar cuenta" wire:model.live="cloudAccountId">

                                    <flux:select.option value="">
                                        Seleccionar cuenta Hik-Connect
                                    </flux:select.option>

                                    @foreach ($this->cloudAccounts as $account)
                                        <flux:select.option value="{{ $account->id }}">

                                            {{ $account->name }}

                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                                @if ($this->cloudAccounts->isEmpty())
                                    <flux:text class="text-xs">

                                        Todavía no hay cuentas Hik-Connect
                                        registradas. Agregá una nueva.

                                    </flux:text>
                                @endif

                            @endif

                            @if ($newCloudAccount)
                                <flux:error name="cloudAccountId" />
                            @endif

                            {{-- CONSULTAR DISPOSITIVOS --}}

                            <flux:button type="button" variant="primary" icon="magnifying-glass" class="w-full"
                                wire:click="loadCloudDevices" wire:loading.attr="disabled"
                                wire:target="loadCloudDevices" :disabled="!$newCloudAccount && !$cloudAccountId">

                                <span wire:loading.remove wire:target="loadCloudDevices">

                                    Consultar dispositivos

                                </span>

                                <span wire:loading wire:target="loadCloudDevices">

                                    Consultando Hik-Connect...

                                </span>

                            </flux:button>

                            {{-- DISPOSITIVOS ENCONTRADOS --}}

                            @if (count($cloudDevices) > 0)

                                <flux:separator />

                                <div class="flex items-center gap-2">

                                    <flux:icon.check-circle class="size-5 text-green-500" />

                                    <span
                                        class="text-sm font-medium
                                                 text-green-600
                                                 dark:text-green-400">

                                        {{ count($cloudDevices) }}
                                        dispositivos encontrados

                                    </span>

                                </div>

                                <flux:select label="Seleccionar dispositivo" wire:model.live="serialNumber">

                                    <flux:select.option value="">
                                        Seleccionar dispositivo
                                    </flux:select.option>

                                    @foreach ($cloudDevices as $cloudDevice)
                                        <flux:select.option value="{{ $cloudDevice['serial'] }}">

                                            {{ $cloudDevice['name'] ?: $cloudDevice['serial'] }}

                                            ({{ $cloudDevice['channels_count'] ?? count($cloudDevice['channels'] ?? []) }}
                                            canales)
                                        </flux:select.option>
                                    @endforeach

                                </flux:select>

                                @if ($serialNumber)
                                    <div
                                        class="flex flex-wrap items-center
                                                justify-between gap-2
                                                rounded-lg bg-zinc-100 p-3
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

                                <div
                                    class="flex flex-wrap items-center
                                            justify-between gap-2">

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
                                            wire:click="selectAllCloudChannels">

                                            Todas

                                        </flux:button>

                                        <flux:button type="button" size="xs" variant="ghost"
                                            wire:click="clearCloudChannels">

                                            Ninguna

                                        </flux:button>

                                    </div>

                                </div>

                                <div
                                    class="max-h-64 space-y-2
                                            overflow-y-auto pr-1">

                                    @foreach ($cloudChannels as $channel)
                                        <label wire:key="hik-channel-{{ $serialNumber }}-{{ $channel['channel'] }}"
                                            class="flex cursor-pointer items-center
                                                   gap-3 rounded-lg border
                                                   border-zinc-200 p-3
                                                   transition hover:bg-zinc-50
                                                   dark:border-zinc-700
                                                   dark:hover:bg-zinc-800">

                                            <input type="checkbox" wire:model.live="selectedChannels"
                                                value="{{ $channel['channel'] }}"
                                                class="size-4 rounded
                                                       border-zinc-300
                                                       text-blue-600
                                                       focus:ring-blue-500
                                                       dark:border-zinc-600
                                                       dark:bg-zinc-800" />

                                            <div
                                                class="flex size-9 shrink-0
                                                        items-center justify-center
                                                        rounded-lg bg-zinc-100
                                                        dark:bg-zinc-800">

                                                <flux:icon.server class="size-5 text-zinc-500" />

                                            </div>

                                            <div class="min-w-0 flex-1">

                                                <div class="truncate text-sm font-medium">

                                                    {{ $channel['name'] ?: 'Canal ' . $channel['channel'] }}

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

                                <flux:error name="selectedChannels" />

                                <flux:error name="selectedChannels.*" />

                                {{-- RESUMEN DE IMPORTACIÓN --}}

                                <div
                                    class="rounded-lg border
                                            border-zinc-200 bg-zinc-50 p-3
                                            dark:border-zinc-700
                                            dark:bg-zinc-800/50">

                                    <div
                                        class="grid grid-cols-3
                                                divide-x divide-zinc-200
                                                text-center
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

                                    Se creará un stream principal para
                                    grabación y uno secundario para
                                    visualización en vivo por cada cámara.

                                </flux:text>

                            @endif

                        </div>

                    @endif

                </div>

                {{-- DAHUA P2P --}}
            @elseif ($isEzviz)
                @include('livewire.devices.partials.form.ezviz')
            @elseif ($isDahuaP2p)
                <div class="space-y-4">

                    <div
                        class="flex items-start gap-3 rounded-lg
                                border border-blue-200 bg-blue-50 p-3
                                dark:border-blue-900 dark:bg-blue-950/50">

                        <flux:icon.cloud class="mt-0.5 size-5 shrink-0 text-blue-500" />

                        <div class="space-y-1">

                            <div
                                class="text-sm font-medium
                                        text-blue-700 dark:text-blue-400">

                                Conexión Dahua P2P

                            </div>

                            <div
                                class="text-xs text-blue-600
                                        dark:text-blue-300">

                                Permite conectar el dispositivo mediante
                                su número de serie, sin configurar una
                                dirección IP pública ni abrir puertos
                                en el router.

                            </div>

                        </div>

                    </div>

                    <flux:input label="Número de serie (SN)" placeholder="Ingresá el número de serie del dispositivo"
                        wire:model="serialNumber" autocomplete="off" required />

                    <flux:text class="text-xs">

                        Encontrá el número de serie en la configuración
                        P2P del equipo o en su etiqueta de identificación.
                        El servicio P2P debe estar habilitado y en línea.

                    </flux:text>

                    <div
                        class="rounded-lg border border-zinc-200
                                bg-zinc-50 p-3
                                dark:border-zinc-700 dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.server class="size-4 text-zinc-500" />

                            <span class="text-sm font-medium">
                                Configuración automática
                            </span>

                        </div>

                        <flux:text class="mt-1 text-xs">

                            Atalaya gestionará el túnel P2P y asignará
                            automáticamente el puerto local de conexión.

                        </flux:text>

                    </div>

                </div>

                {{-- DAHUA AUTO REGISTER --}}
            @elseif ($isAutoRegister)
                <div class="space-y-4">

                    {{-- INFORMACIÓN --}}

                    <div
                        class="flex items-start gap-3 rounded-lg
                                border border-blue-200 bg-blue-50 p-3
                                dark:border-blue-900 dark:bg-blue-950/50">

                        <flux:icon.server class="mt-0.5 size-5 shrink-0 text-blue-500" />

                        <div class="space-y-1">

                            <div
                                class="text-sm font-medium
                                        text-blue-700 dark:text-blue-400">

                                Registro activo Dahua

                            </div>

                            <div
                                class="text-xs text-blue-600
                                        dark:text-blue-300">

                                El dispositivo inicia una conexión saliente
                                hacia el servidor de Atalaya.

                                No requiere una dirección IP pública en
                                el sitio, VPN ni apertura de puertos en
                                el router del cliente.

                            </div>

                        </div>

                    </div>

                    {{-- CONFIGURACIÓN DEL DVR --}}

                    <div
                        class="space-y-4 rounded-xl
                                border border-zinc-200 bg-zinc-50 p-4
                                dark:border-zinc-700 dark:bg-zinc-800/50">

                        <div class="flex items-center gap-2">

                            <flux:icon.server class="size-5 text-zinc-500" />

                            <flux:heading>
                                Configuración en el dispositivo
                            </flux:heading>

                        </div>

                        <flux:text class="text-xs">

                            Ingresá a la configuración de red del
                            dispositivo Dahua y habilitá Registro activo
                            (Auto Register).

                            Utilizá los siguientes datos:

                        </flux:text>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                            {{-- SERVIDOR --}}

                            <div class="space-y-1">

                                <flux:text class="text-xs">
                                    Dirección del servidor
                                </flux:text>

                                <div
                                    class="rounded-lg border
                                            border-zinc-200 bg-white p-3
                                            font-mono text-sm
                                            dark:border-zinc-700
                                            dark:bg-zinc-900">

                                    {{ config('services.dahua_auto_register.host', '191.96.251.142') }}

                                </div>

                            </div>

                            {{-- PUERTO --}}

                            <div class="space-y-1">

                                <flux:text class="text-xs">
                                    Puerto
                                </flux:text>

                                <div
                                    class="rounded-lg border
                                            border-zinc-200 bg-white p-3
                                            font-mono text-sm
                                            dark:border-zinc-700
                                            dark:bg-zinc-900">

                                    {{ config('services.dahua_auto_register.port', 9500) }}

                                </div>

                            </div>

                        </div>

                        {{-- IDENTIFICADOR --}}

                        <div class="space-y-1">

                            <flux:text class="text-xs">
                                ID de registro
                            </flux:text>

                            @if ($deviceId)
                                <div
                                    class="rounded-lg border
                                            border-zinc-200 bg-white p-3
                                            font-mono text-sm font-medium
                                            dark:border-zinc-700
                                            dark:bg-zinc-900">

                                    atalaya-dvr-{{ $deviceId }}

                                </div>

                                <flux:text class="text-xs">

                                    Copiá este identificador exactamente
                                    como aparece en el campo ID de
                                    Registro activo del dispositivo.

                                </flux:text>
                            @else
                                <div
                                    class="rounded-lg border border-dashed
                                            border-zinc-300 p-3
                                            text-sm text-zinc-500
                                            dark:border-zinc-600
                                            dark:text-zinc-400">

                                    Se generará automáticamente al guardar.

                                </div>

                                <flux:text class="text-xs">

                                    Guardá el dispositivo y volvé a editarlo
                                    para consultar su identificador.

                                </flux:text>
                            @endif

                        </div>

                        <flux:separator />

                        <div class="flex items-start gap-2">

                            <flux:icon.information-circle class="size-4 shrink-0 text-zinc-500" />

                            <flux:text class="text-xs">

                                Registro activo es independiente del
                                servicio P2P y de la aplicación DMSS.

                                Podés mantener ambos servicios habilitados
                                en el dispositivo.

                            </flux:text>

                        </div>

                    </div>

                </div>

                {{-- VPN Y CONEXIÓN DIRECTA --}}
            @else
                @if ($connectionType === 'vpn')

                    <flux:select label="Gateway" wire:model="gatewayId">

                        <flux:select.option value="">
                            Sin gateway asignado
                        </flux:select.option>

                        @foreach ($gateways as $gateway)
                            <flux:select.option value="{{ $gateway->id }}">

                                {{ $gateway->name }}

                                {{ !$gateway->is_active ? '(Inactivo)' : '' }}

                            </flux:select.option>
                        @endforeach

                    </flux:select>

                    @if ($gateways->isEmpty())
                        <flux:text class="text-xs">

                            Todavía no hay gateways registrados.
                            Podés utilizar una VPN existente.

                        </flux:text>
                    @endif

                @endif

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                    <flux:input label="Host / Dirección IP" placeholder="192.168.1.2" wire:model="host" required />

                    <flux:input label="IP local" placeholder="Opcional" wire:model="localIp" />

                    <flux:input type="number" label="Puerto RTSP" min="1" max="65535"
                        wire:model="rtspPort" />

                    <flux:input type="number" label="Puerto HTTP" min="1" max="65535"
                        wire:model="httpPort" />

                </div>

            @endif

        </div>

        {{-- CREDENCIALES LOCALES --}}

        @if (!$isCloudConnection)

            <flux:separator />

            <div class="space-y-4">

                <flux:heading>
                    Credenciales de acceso
                </flux:heading>

                @if ($requiresCredentials)
                    <flux:text class="text-xs">

                        Utilizá el usuario y la contraseña del DVR,
                        NVR o cámara, no las credenciales de tu cuenta DMSS.

                    </flux:text>
                @endif

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                    <flux:input label="Usuario" placeholder="admin" autocomplete="off" wire:model="username"
                        :required="$requiresCredentials && !$deviceId" />

                    <flux:input type="password" label="Contraseña" autocomplete="new-password" wire:model="password"
                        :required="$requiresCredentials && !$deviceId" viewable />

                </div>

                @if ($deviceId)
                    <flux:text class="text-xs">

                        Dejá estos campos vacíos para conservar
                        las credenciales actuales.

                    </flux:text>
                @endif

            </div>

        @endif

        {{-- RECEPCIÓN DE EVENTOS HTTP --}}

        @if (in_array($brand, ['hikvision', 'dahua'], true))
            <flux:separator />

            @include('livewire.devices.partials.form.webhook')
        @endif

        <flux:separator />

        {{-- CONFIGURACIÓN ADICIONAL --}}

        <div class="space-y-4">

            <flux:heading>
                Configuración adicional
            </flux:heading>

            <flux:textarea label="Observaciones" placeholder="Información adicional del dispositivo..."
                rows="3" wire:model="notes" />

            <flux:switch label="Dispositivo activo" wire:model="isActive" :disabled="$editingCloudConnection" />

        </div>

        {{-- INFORMACIÓN DAHUA P2P --}}

        @if ($isDahuaP2p)
            <div
                class="flex items-start gap-2 rounded-lg
                        border border-amber-200 bg-amber-50 p-3
                        dark:border-amber-900 dark:bg-amber-950/50">

                <flux:icon.information-circle class="size-5 shrink-0 text-amber-500" />

                <div class="text-xs text-amber-700 dark:text-amber-400">

                    Una vez guardado el dispositivo, utilizá el botón
                    Conectar P2P para establecer la conexión.

                </div>

            </div>
        @endif

        {{-- INFORMACIÓN AUTO REGISTER --}}

        @if ($isAutoRegister)
            <div
                class="flex items-start gap-2 rounded-lg
                        border border-amber-200 bg-amber-50 p-3
                        dark:border-amber-900 dark:bg-amber-950/50">

                <flux:icon.information-circle class="size-5 shrink-0 text-amber-500" />

                <div class="text-xs text-amber-700 dark:text-amber-400">

                    Guardá el dispositivo y configurá Registro activo
                    en el equipo Dahua con los datos indicados.

                    La conexión se iniciará desde el dispositivo cuando
                    el servicio de registro esté disponible.

                </div>

            </div>
        @endif

        {{-- INFORMACIÓN HIK-CONNECT --}}

        @if ($isHikConnect && !$deviceId)
            <div
                class="flex items-start gap-2 rounded-lg
                        border border-blue-200 bg-blue-50 p-3
                        dark:border-blue-900 dark:bg-blue-950/50">

                <flux:icon.information-circle class="size-5 shrink-0 text-blue-500" />

                <div class="text-xs text-blue-700 dark:text-blue-400">

                    Los dispositivos y cámaras se importarán a Atalaya.
                    La transmisión de video se iniciará bajo demanda
                    cuando sea solicitada.

                </div>

            </div>
        @endif

        <flux:separator />

        {{-- BOTONES --}}

        <div class="flex justify-end gap-2">

            <flux:button type="button" variant="ghost" wire:click="closeModal" wire:loading.attr="disabled"
                wire:target="save,loadCloudDevices,loadEzvizDevices,loginEzviz,submitEzvizCaptcha,verifyEzvizCode">

                Cancelar

            </flux:button>

            <flux:button type="submit" variant="primary" wire:loading.attr="disabled"
                wire:target="save,loadCloudDevices,loadEzvizDevices,loginEzviz,submitEzvizCaptcha,verifyEzvizCode"
                :disabled="$isCloudConnection && !$deviceId && (
                    ($isEzviz && $ezvizAuthStep !== 'authenticated') ||
                    !$cloudAccountId ||
                    !$serialNumber ||
                    count($selectedChannels) === 0
                )">

                <span wire:loading.remove wire:target="save">

                    @if ($deviceId)
                        Guardar cambios
                    @elseif ($isCloudConnection)
                        Importar dispositivo
                    @else
                        Agregar dispositivo
                    @endif

                </span>

                <span wire:loading wire:target="save">

                    {{ $isCloudConnection && !$deviceId ? 'Importando...' : 'Guardando...' }}

                </span>

            </flux:button>

        </div>

    </form>

</flux:modal>
