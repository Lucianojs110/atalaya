@php
    if (!$device->is_active) {
        $statusLabel = 'Desactivado';
        $statusColor = 'zinc';
    } elseif ($device->usesDahuaP2p()) {
        [$statusLabel, $statusColor] = match ($device->p2p_status) {
            'connected' => ['Conectado', 'green'],
            'connecting' => ['Conectando', 'amber'],
            'disconnected' => ['Desconectado', 'zinc'],
            'error' => ['Error P2P', 'red'],

            default => ['Sin comprobar', 'zinc'],
        };
    } elseif ($device->usesDahuaAutoRegister()) {
        [$statusLabel, $statusColor] = match ($device->status) {
            'online' => ['En línea', 'green'],
            'offline' => ['Desconectado', 'zinc'],
            'error' => ['Error', 'red'],

            default => [$device->last_error ? 'Sin comprobar' : 'Esperando DVR', 'amber'],
        };
    } else {
        [$statusLabel, $statusColor] = match ($device->status) {
            'online' => ['En línea', 'green'],
            'offline' => ['Desconectado', 'zinc'],
            'error' => ['Error', 'red'],

            default => ['Sin comprobar', 'zinc'],
        };
    }

    $lastError = $device->usesDahuaP2p() ? $device->p2p_last_error : $device->last_error;

    $lastChecked = $device->usesDahuaP2p() ? $device->p2p_last_checked_at : $device->last_checked_at;
@endphp

<div class="space-y-1">

    <flux:badge size="sm" :color="$statusColor">

        @if ($device->is_active && $device->usesDahuaP2p() && $device->isP2pConnecting())
            <flux:icon.arrow-path class="mr-1 size-3 animate-spin" />
        @endif

        {{ $statusLabel }}

    </flux:badge>

    @if ($device->is_active && $lastChecked)
        <div class="text-xs text-zinc-500" title="{{ $lastChecked->format('d/m/Y H:i:s') }}">

            {{ $lastChecked->diffForHumans() }}

        </div>
    @endif

    @if ($device->is_active && $lastError)
        <div class="max-w-48 truncate text-xs text-red-600 dark:text-red-400" title="{{ $lastError }}">

            {{ $lastError }}

        </div>
    @endif

</div>
