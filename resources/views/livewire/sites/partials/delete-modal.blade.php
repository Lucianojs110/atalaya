<flux:modal name="delete-site" wire:model.self="showDeleteModal" class="w-full md:w-[480px]" :dismissible="false">
    <div class="space-y-6">

        {{-- Encabezado --}}
        <div class="flex items-start gap-4">

            <div
                class="flex size-12 shrink-0 items-center
                        justify-center rounded-full bg-red-100
                        text-red-600 dark:bg-red-950
                        dark:text-red-400">

                <flux:icon.trash class="size-6" />

            </div>

            <div class="min-w-0">

                <flux:heading size="lg">
                    Eliminar instalación
                </flux:heading>

                <flux:subheading class="mt-1">
                    Esta acción eliminará la instalación de Atalaya.
                </flux:subheading>

            </div>

        </div>

        {{-- Instalación seleccionada --}}
        <div
            class="rounded-lg border border-zinc-200
                    bg-zinc-50 p-4 dark:border-zinc-700
                    dark:bg-zinc-800">

            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                Instalación seleccionada
            </div>

            <div class="mt-1 break-words font-semibold">
                {{ $deleteSiteName }}
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4">

                <div>

                    <div class="flex items-center gap-2 text-zinc-500">

                        <flux:icon.server class="size-4" />

                        <span class="text-xs">
                            Dispositivos
                        </span>

                    </div>

                    <div class="mt-1 text-xl font-semibold">
                        {{ $deleteDevicesCount }}
                    </div>

                </div>

                <div>

                    <div class="flex items-center gap-2 text-zinc-500">

                        <flux:icon.video-camera class="size-4" />

                        <span class="text-xs">
                            Cámaras
                        </span>

                    </div>

                    <div class="mt-1 text-xl font-semibold">
                        {{ $deleteCamerasCount }}
                    </div>

                </div>

            </div>

        </div>

        {{-- Información --}}
        <div class="space-y-2 text-sm text-zinc-600
                    dark:text-zinc-400">

            <p>Al eliminar esta instalación:</p>

            <ul class="list-disc space-y-1 pl-5">

                <li>Se eliminarán todos sus dispositivos.</li>

                <li>Se eliminarán sus cámaras y streams.</li>

                <li>Se liberarán las conexiones asociadas a los dispositivos.</li>

                <li>Se desactivará el acceso de los usuarios asignados.</li>

                <li>Se conservarán las grabaciones existentes.</li>

            </ul>

        </div>

        {{-- Advertencia --}}
        <div
            class="rounded-lg border border-red-200
                    bg-red-50 p-3 text-sm text-red-700
                    dark:border-red-900 dark:bg-red-950
                    dark:text-red-400">

            ¿Estás seguro de que querés eliminar esta instalación
            y todos sus dispositivos?

        </div>

        {{-- Acciones --}}
        <div class="flex justify-end gap-2">

            <flux:button variant="ghost" wire:click="cancelDelete" wire:loading.attr="disabled"
                wire:target="deleteSite">
                Cancelar
            </flux:button>

            <flux:button variant="danger" icon="trash" wire:click="deleteSite" wire:loading.attr="disabled"
                wire:target="deleteSite">

                <span wire:loading.remove wire:target="deleteSite">
                    Eliminar instalación
                </span>

                <span wire:loading wire:target="deleteSite">
                    Procesando...
                </span>

            </flux:button>

        </div>

    </div>
</flux:modal>
