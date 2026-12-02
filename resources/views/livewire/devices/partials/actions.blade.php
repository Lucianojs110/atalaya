@can('update', $device)

    <div class="flex flex-wrap items-center gap-1">

        {{-- ACCIONES REGISTRO ACTIVO DAHUA --}}

        @if ($device->usesDahuaAutoRegister())
            @if ($device->is_active)
                {{-- Autorizar y sincronizar --}}

                <flux:button variant="ghost" size="sm" icon="arrow-path" title="Sincronizar Registro activo"
                    wire:click="syncAutoRegister({{ $device->id }})" wire:loading.attr="disabled" />

                {{-- Consultar estado --}}

                <flux:button variant="ghost" size="sm" icon="signal" title="Comprobar Registro activo"
                    wire:click="checkAutoRegister({{ $device->id }})" wire:loading.attr="disabled" />
            @endif
        @endif

        {{-- ACCIONES EXCLUSIVAS DAHUA P2P --}}

        @if ($device->usesDahuaP2p())

            @if (config('p2p.enabled') && $device->is_active)
                {{-- Conectar o reconectar --}}

                @if (in_array($device->p2p_status, ['disconnected', 'error']))
                    <flux:button variant="primary" size="sm" icon="play"
                        wire:click="connectP2p({{ $device->id }})" wire:loading.attr="disabled">

                        {{ $device->p2p_status === 'error' ? 'Reconectar' : 'Conectar' }}

                    </flux:button>

                    {{-- Dispositivo conectado --}}
                @elseif ($device->p2p_status === 'connected')
                    {{-- Reiniciar --}}

                    <flux:button variant="ghost" size="sm" icon="arrow-path" title="Reiniciar conexión P2P"
                        wire:click="restartP2p({{ $device->id }})"
                        wire:confirm="¿Reiniciar la conexión P2P? El video se interrumpirá temporalmente."
                        wire:loading.attr="disabled" />

                    {{-- Comprobar --}}

                    <flux:button variant="ghost" size="sm" icon="signal" title="Comprobar conexión P2P"
                        wire:click="checkP2p({{ $device->id }})" wire:loading.attr="disabled" />

                    {{-- Conexión en proceso --}}
                @elseif ($device->p2p_status === 'connecting')
                    <div class="flex items-center gap-2 px-2 text-xs text-amber-500">

                        <flux:icon.arrow-path class="size-4 animate-spin" />

                        Conectando

                    </div>
                @endif
            @endif

            {{-- Desconectar P2P --}}

            @if (in_array($device->p2p_status, ['connected', 'connecting', 'error']))
                <flux:button variant="ghost" size="sm" icon="stop" title="Desconectar P2P"
                    class="text-red-600 dark:text-red-400" wire:click="disconnectP2p({{ $device->id }})"
                    wire:confirm="¿Desconectar este dispositivo P2P?" wire:loading.attr="disabled" />
            @endif

            {{-- Liberar conexión P2P --}}

            @if (filled($device->p2p_container_name) && !$device->isP2pConnecting())
                <flux:button variant="ghost" size="sm" icon="trash" title="Liberar conexión P2P"
                    class="text-red-600 dark:text-red-400" wire:click="releaseP2p({{ $device->id }})"
                    wire:confirm="¿Liberar la conexión P2P? Se eliminará el túnel y se interrumpirá el video, pero se conservarán las cámaras."
                    wire:loading.attr="disabled" />
            @endif

        @endif

        {{-- EDITAR DISPOSITIVO --}}

        @php
            $editDisabled =
                $device->usesDahuaP2p() && (filled($device->p2p_container_name) || $device->isP2pConnecting());
        @endphp

        <flux:button variant="ghost" size="sm" icon="pencil-square"
            title="{{ $editDisabled ? 'Primero debe liberar la conexión P2P' : 'Editar dispositivo' }}"
            wire:click="edit({{ $device->id }})" wire:loading.attr="disabled" :disabled="$editDisabled" />

    </div>

@endcan
