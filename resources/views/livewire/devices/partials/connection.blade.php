@if ($device->usesP2p())

    <div class="font-medium text-blue-600 dark:text-blue-400">
        P2P Cloud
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
@else
    <div class="font-medium">
        {{ $device->host }}
    </div>

    <div class="text-xs text-zinc-500">
        {{ $device->connection_type_label }}
        · RTSP {{ $device->rtsp_port }}
    </div>

@endif
