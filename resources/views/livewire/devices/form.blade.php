<div>

    @if ($site)
        @can('create', [\App\Models\Device::class, $site])
            @include('livewire.devices.partials.modal')
        @endcan
    @endif

</div>
