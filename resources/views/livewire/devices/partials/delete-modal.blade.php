<flux:modal wire:model="showDeleteModal" class="md:w-[450px]" :dismissible="false">

    <div class="space-y-6">

        {{-- ENCABEZADO --}}

        <div class="flex items-start gap-4">

            <div
                class="flex size-12 shrink-0 items-center justify-center
                        rounded-full bg-red-100 text-red-600
                        dark:bg-red-950 dark:text-red-400">

                <flux:icon.trash class="size-6" />

            </div>

            <div class="min-w-0">

                <flux:heading size="lg">
                    Eliminar dispositivo
                </flux:heading>

                <flux:subheading class="mt-1">
                    Esta acción eliminará el dispositivo de Atalaya.
                </flux:subheading>

            </div>

        </div>

        {{-- DISPOSITIVO SELECCIONADO --}}

        <div
            class="rounded-lg border border-zinc-200
                    bg-zinc-50 p-3
                    dark:border-zinc-700 dark:bg-zinc-800">

            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                Dispositivo seleccionado
            </div>

            <div class="mt-1 break-words font-medium">
                {{ $deleteDeviceName }}
            </div>

        </div>

        {{-- ADVERTENCIA --}}

        <div class="space-y-2 text-sm text-zinc-600 dark:text-zinc-400">

            <p>Al eliminar este dispositivo:</p>

            <ul class="list-disc space-y-1 pl-5">

                <li>Se detendrán las transmisiones activas.</li>

                <li>Se eliminarán sus cámaras y streams del listado.</li>

                <li>Se liberarán sus conexiones asociadas.</li>

                <li>Se conservarán las grabaciones existentes.</li>

            </ul>

        </div>

        <div
            class="rounded-lg border border-red-200
                    bg-red-50 p-3 text-sm text-red-700
                    dark:border-red-900 dark:bg-red-950
                    dark:text-red-400">

            ¿Estás seguro de que querés eliminar este dispositivo?

        </div>

        {{-- ACCIONES --}}

        <div class="flex justify-end gap-2">

            <flux:button variant="ghost" wire:click="cancelDelete" wire:loading.attr="disabled"
                wire:target="deleteDevice">
                Cancelar
            </flux:button>

            <flux:button variant="danger" icon="trash" wire:click="deleteDevice" wire:loading.attr="disabled"
                wire:target="deleteDevice">

                <span wire:loading.remove wire:target="deleteDevice">
                    Eliminar dispositivo
                </span>

                <span wire:loading wire:target="deleteDevice">
                    Eliminando...
                </span>

            </flux:button>

        </div>

    </div>

</flux:modal>
