<?php

namespace App\Livewire\Devices;

use App\Jobs\P2p\ConnectP2pDeviceJob;
use App\Jobs\P2p\DisconnectP2pDeviceJob;
use App\Jobs\P2p\RestartP2pDeviceJob;
use App\Jobs\P2p\CheckP2pDeviceJob;
use App\Models\Device;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use App\Jobs\P2p\ReleaseP2pDeviceJob;
use App\Services\Cameras\DeviceSyncService;
use Throwable;
use App\Services\Cameras\DeviceDeletionService;
use App\Jobs\P2p\DeleteDeviceJob;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;
    use AuthorizesRequests;

    public string $search = '';
    public string $filterSite = '';
    public string $filterType = '';
    public string $filterBrand = '';
    public string $filterStatus = '';
    public string $filterConnection = '';

    public bool $showDeleteModal = false;

    #[\Livewire\Attributes\Locked]
    public ?int $deleteDeviceId = null;

    public string $deleteDeviceName = '';

    /*
    |--------------------------------------------------------------------------
    | Consultas
    |--------------------------------------------------------------------------
    */

    protected function availableDevices(): Builder
    {
        return Device::query()
            ->accessibleBy(auth()->user());
    }

    protected function availableSites(): Builder
    {
        $user = auth()->user();

        $query = Site::query()
            ->accessibleBy($user);

        if (! $user->isSuperAdmin()) {
            $query->active();
        }

        return $query;
    }

    /*
    |--------------------------------------------------------------------------
    | Filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterSite(): void
    {
        $this->resetPage();
    }

    public function updatedFilterType(): void
    {
        $this->resetPage();
    }

    public function updatedFilterBrand(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatedFilterConnection(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'filterSite',
            'filterType',
            'filterBrand',
            'filterStatus',
            'filterConnection',
        ]);

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas
    |--------------------------------------------------------------------------
    */

    protected function getStatistics(): array
    {
        $query = $this->availableDevices();

        return [
            'total' => (clone $query)->count(),

            'online' => (clone $query)
                ->active()
                ->online()
                ->count(),

            'offline' => (clone $query)
                ->active()
                ->whereIn('status', [
                    Device::STATUS_OFFLINE,
                    Device::STATUS_ERROR,
                ])
                ->count(),

            'unknown' => (clone $query)
                ->active()
                ->where('status', Device::STATUS_UNKNOWN)
                ->count(),

            'inactive' => (clone $query)
                ->where('is_active', false)
                ->count(),

            'p2p_total' => (clone $query)
                ->p2p()
                ->count(),

            'p2p_connected' => (clone $query)
                ->active()
                ->p2p()
                ->where(
                    'p2p_status',
                    Device::P2P_CONNECTED
                )
                ->count(),

            'auto_register_total' => (clone $query)
                ->where(
                    'connection_type',
                    Device::CONNECTION_AUTO_REGISTER
                )
                ->count(),

            'auto_register_connected' => (clone $query)
                ->active()
                ->where(
                    'connection_type',
                    Device::CONNECTION_AUTO_REGISTER
                )
                ->online()
                ->count(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Obtener dispositivo P2P
    |--------------------------------------------------------------------------
    */

    protected function getP2pDevice(int $deviceId): Device
    {
        $device = $this->availableDevices()
            ->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (
            ! $device->usesP2p()
            || ! $device->supportsP2p()
        ) {
            throw ValidationException::withMessages([
                'p2p' => 'El dispositivo no es compatible con P2P.',
            ]);
        }

        return $device;
    }

    /*
    |--------------------------------------------------------------------------
    | Validar disponibilidad P2P
    |--------------------------------------------------------------------------
    */

    protected function canStartP2p(Device $device): bool
    {
        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return false;
        }

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return false;
        }

        if (! $device->isP2pConfigured()) {

            session()->flash(
                'device-error',
                'La configuración P2P está incompleta.'
            );

            return false;
        }

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'Hay una conexión P2P en proceso.'
            );

            return false;
        }

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Conectar P2P
    |--------------------------------------------------------------------------
    */

    public function connectP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! $this->canStartP2p($device)) {
            return;
        }

        $device->requestP2pConnection();

        ConnectP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de conexión P2P enviada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Desconectar P2P
    |--------------------------------------------------------------------------
    */

    public function disconnectP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        $device->requestP2pDisconnection();

        DisconnectP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de desconexión P2P enviada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar P2P
    |--------------------------------------------------------------------------
    */

    public function restartP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! $this->canStartP2p($device)) {
            return;
        }
        $device->requestP2pConnection();

        RestartP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de reinicio P2P enviada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar P2P
    |--------------------------------------------------------------------------
    */

    public function checkP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (
            ! config('p2p.enabled')
            || ! $device->is_active
            || ! $device->isP2pConnected()
        ) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene una conexión P2P activa.'
            );

            return;
        }

        CheckP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Comprobación P2P solicitada.'
        );
    }

    public function releaseP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if ($device->isP2pConnecting()) {
            session()->flash(
                'device-error',
                'Hay una conexión P2P en proceso.'
            );

            return;
        }

        if (blank($device->p2p_container_name)) {
            session()->flash(
                'device-error',
                'El dispositivo no tiene un túnel P2P asignado.'
            );

            return;
        }

        $device->requestP2pDisconnection();

        ReleaseP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de liberación P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    /*
|--------------------------------------------------------------------------
| Obtener dispositivo Registro activo
|--------------------------------------------------------------------------
*/

    protected function getAutoRegisterDevice(int $deviceId): Device
    {
        $device = $this->availableDevices()
            ->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (! $device->usesDahuaAutoRegister()) {

            throw ValidationException::withMessages([
                'connectionType' =>
                'El dispositivo no utiliza Registro activo.',
            ]);
        }

        return $device;
    }

    /*
|--------------------------------------------------------------------------
| Sincronizar Registro activo
|--------------------------------------------------------------------------
*/

    public function syncAutoRegister(int $deviceId): void
    {
        $device = $this->getAutoRegisterDevice($deviceId);

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        try {

            app(DeviceSyncService::class)->sync($device);

            $device->refresh();

            if ($device->status === Device::STATUS_ERROR) {

                session()->flash(
                    'device-error',
                    'El SDK informó un error de conexión.'
                );
            } else {

                $message = $device->isOnline()
                    ? 'Dispositivo conectado correctamente.'
                    : 'Dispositivo autorizado. Esperando conexión del DVR.';

                session()->flash(
                    'device-success',
                    $message
                );
            }
        } catch (Throwable $exception) {

            session()->flash(
                'device-error',
                'No se pudo sincronizar el dispositivo con Dahua SDK.'
            );
        }

        $this->dispatch('devices-updated');
    }

    /*
|--------------------------------------------------------------------------
| Comprobar Registro activo
|--------------------------------------------------------------------------
*/

    public function checkAutoRegister(int $deviceId): void
    {
        $device = $this->getAutoRegisterDevice($deviceId);

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        try {

            $response = app(DeviceSyncService::class)
                ->refreshAutoRegisterStatus($device);

            $status = $response['status'] ?? null;

            $message = match ($status) {

                'online' =>
                'El dispositivo está conectado.',

                'waiting' =>
                'Esperando conexión del DVR.',

                'connecting' =>
                'El DVR está intentando conectarse.',

                'offline' =>
                'El dispositivo está desconectado.',

                'error' =>
                'El SDK informó un error de conexión.',

                default =>
                'Estado del dispositivo desconocido.',
            };

            session()->flash(
                $status === 'error'
                    ? 'device-error'
                    : 'device-success',
                $message
            );
        } catch (Throwable $exception) {

            session()->flash(
                'device-error',
                'No se pudo consultar el estado del dispositivo.'
            );
        }

        $this->dispatch('devices-updated');
    }


    /*
|--------------------------------------------------------------------------
| Eliminar dispositivo
|--------------------------------------------------------------------------
*/

    public function confirmDelete(int $deviceId): void
    {
        $device = $this->availableDevices()
            ->findOrFail($deviceId);

        $this->authorize('delete', $device);

        $this->deleteDeviceId = $device->id;

        $this->deleteDeviceName = $device->name;

        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->reset([
            'showDeleteModal',
            'deleteDeviceId',
            'deleteDeviceName',
        ]);
    }

    public function deleteDevice(): void
    {
        if (! $this->deleteDeviceId) {
            return;
        }

        $device = $this->availableDevices()
            ->findOrFail($this->deleteDeviceId);

        $this->authorize('delete', $device);

        try {
            if ($device->usesDahuaP2p()) {
                DeleteDeviceJob::dispatch($device->id);

                $this->cancelDelete();

                session()->flash(
                    'device-success',
                    'Eliminación del dispositivo solicitada.'
                );

                $this->dispatch('devices-updated');

                return;
            }

            app(DeviceDeletionService::class)->delete($device);
        } catch (Throwable $exception) {

            $this->cancelDelete();

            session()->flash(
                'device-error',
                'No se pudo eliminar el dispositivo. '
                    . 'Verificá sus conexiones y volvé a intentar.'
            );

            $this->dispatch('devices-updated');

            return;
        }

        $this->cancelDelete();

        $this->resetPage();

        session()->flash(
            'device-success',
            'Dispositivo eliminado correctamente.'
        );

        $this->dispatch('devices-updated');
    }
    /*
    |--------------------------------------------------------------------------
    | Editar dispositivo
    |--------------------------------------------------------------------------
    */

    public function edit(int $deviceId): void
    {
        $device = $this->availableDevices()
            ->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (filled($device->p2p_container_name)) {

            session()->flash(
                'device-error',
                'El dispositivo tiene un túnel P2P asignado.'
            );

            return;
        }

        $this->dispatch(
            'edit-device',
            deviceId: $device->id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar listado
    |--------------------------------------------------------------------------
    */
    #[On('devices-updated')]
    public function refreshDeviceStatus(): void
    {
        // Livewire vuelve a ejecutar render().
    }

    public function refreshP2pStatus(): void
    {
        $this->refreshDeviceStatus();
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $query = $this->availableDevices()
            ->with([
                'site',
                'gateway',
                'cloudAccount',
            ])
            ->withCount('cameras');

        $search = trim($this->search);

        if ($search !== '') {

            $query->where(function (Builder $query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('host', 'like', "%{$search}%")
                    ->orWhere('local_ip', 'like', "%{$search}%")
                    ->orWhereHas(
                        'site',
                        function (Builder $query) use ($search) {
                            $query->where(
                                'name',
                                'like',
                                "%{$search}%"
                            );
                        }
                    );
            });
        }

        if ($this->filterSite !== '') {
            $query->where('site_id', $this->filterSite);
        }

        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }

        if ($this->filterBrand !== '') {
            $query->where('brand', $this->filterBrand);
        }

        if ($this->filterConnection !== '') {

            $query->where(
                'connection_type',
                $this->filterConnection
            );
        }

        if ($this->filterStatus === 'inactive') {

            $query->where('is_active', false);
        } elseif (in_array($this->filterStatus, [
            'p2p_connected',
            'p2p_disconnected',
            'p2p_connecting',
            'p2p_error',
        ], true)) {

            $query->active()
                ->p2p()
                ->where(
                    'p2p_status',
                    substr($this->filterStatus, 4)
                );
        } elseif ($this->filterStatus !== '') {

            $query->active()
                ->where('status', $this->filterStatus);
        }

        return view('livewire.devices.index', [

            'devices' => $query
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(15),

            'sites' => $this->availableSites()
                ->orderBy('name')
                ->get(['id', 'name']),

            'statistics' => $this->getStatistics(),

        ]);
    }
}
