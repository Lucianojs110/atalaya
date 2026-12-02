{{-- HIK-CONNECT --}}

@if ($device->usesHikConnect())

    <div class="font-medium text-blue-600 dark:text-blue-400">
        Hik-Connect
    </div>

    @if ($device->serial_number)
        <div class="text-xs text-zinc-500">
            SN: {{ $device->serial_number }}
        </div>
    @endif

    @if (auth()->user()->isSuperAdmin())
        <div class="text-xs text-zinc-500">
            Cuenta: {{ $device->cloudAccount?->name ?? 'Sin cuenta vinculada' }}
        </div>
    @endif

    <div class="text-xs text-zinc-500">
        Conexión bajo demanda
    </div>

    {{-- DAHUA REGISTRO ACTIVO --}}
@elseif ($device->usesDahuaAutoRegister())
    <div class="font-medium text-blue-600 dark:text-blue-400">
        Registro activo
    </div>

    <div class="break-all text-xs text-zinc-500">
        ID: {{ $device->auto_register_id }}
    </div>

    @if ($device->serial_number)
        <div class="text-xs text-zinc-500">
            SN: {{ $device->serial_number }}
        </div>
    @endif

    <div class="text-xs text-zinc-500">
        Dahua NetSDK
    </div>

    {{-- DAHUA P2P --}}
@elseif ($device->usesDahuaP2p())
    <div class="font-medium text-blue-600 dark:text-blue-400">
        Dahua P2P
    </div>

    @if ($device->serial_number)
        <div class="text-xs text-zinc-500">
            SN: {{ $device->serial_number }}
        </div>
    @endif

    <div class="text-xs text-zinc-500">

        @if ($device->p2p_local_port)
            Puerto local: {{ $device->p2p_local_port }}
        @else
            Puerto sin asignar
        @endif

    </div>

    {{-- CONEXIÓN DIRECTA O VPN --}}
@else
    <div class="font-medium">
        {{ $device->host }}
    </div>

    <div class="text-xs text-zinc-500">

        {{ $device->connection_type_label }}
        · RTSP {{ $device->rtsp_port }}

    </div>

@endif
