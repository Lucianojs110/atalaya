<?php

namespace App\Livewire\Devices\Concerns;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;
use App\Jobs\P2p\ConnectP2pDeviceJob;
use App\Jobs\P2p\DisconnectP2pDeviceJob;
use App\Jobs\P2p\RestartP2pDeviceJob;
use App\Jobs\P2p\CheckP2pDeviceJob;
use App\Jobs\P2p\ReleaseP2pDeviceJob;
use App\Models\CloudAccount;
use App\Services\P2p\HikConnectImportService;
use Livewire\Attributes\Computed;
use App\Services\Cameras\DeviceDeletionService;
use App\Jobs\P2p\DeleteDeviceJob;

trait HasDeviceForm
{
    #[Locked]
    public ?int $deviceId = null;

    public bool $showModal = false;

    public string $name = '';

    public string $type = Device::TYPE_IP_CAMERA;

    public string $brand = Device::BRAND_HIKVISION;

    public string $model = '';

    public string $serialNumber = '';

    public string $connectionType = Device::CONNECTION_VPN;

    public $gatewayId = null;

    public string $host = '';

    public string $localIp = '';

    public $rtspPort = 554;

    public $httpPort = 80;

    public string $username = '';

    public string $password = '';

    public $channelsCount = 1;

    public bool $isActive = true;

    public string $notes = '';

    public function updatedType(): void
    {
        if ($this->type === Device::TYPE_IP_CAMERA) {
            $this->channelsCount = 1;
        }
    }

    public function updatedBrand(): void
    {
        if (
            ! in_array($this->brand, [
                Device::BRAND_DAHUA,
                Device::BRAND_HIKVISION,
                Device::BRAND_EZVIZ,
            ], true)
            && $this->connectionType === Device::CONNECTION_P2P
        ) {
            $this->connectionType = Device::CONNECTION_VPN;
        }

        if (
            $this->brand !== Device::BRAND_DAHUA
            && $this->connectionType === Device::CONNECTION_AUTO_REGISTER
        ) {
            $this->connectionType = Device::CONNECTION_VPN;
        }

        $this->resetCloudForm();

        $this->resetValidation('connectionType');
    }

    public function updatedConnectionType(): void
    {
        if ($this->connectionType !== Device::CONNECTION_VPN) {
            $this->gatewayId = null;
        }

        $this->resetCloudForm();

        $this->resetValidation([
            'host',
            'localIp',
            'gatewayId',
            'rtspPort',
            'httpPort',
            'serialNumber',
            'username',
            'password',
            'connectionType',
        ]);
    }

    protected function resetForm(): void
    {
        $this->reset([
            'deviceId',
            'name',
            'type',
            'brand',
            'model',
            'serialNumber',
            'connectionType',
            'gatewayId',
            'host',
            'localIp',
            'rtspPort',
            'httpPort',
            'username',
            'password',
            'channelsCount',
            'isActive',
            'notes',
        ]);
        $this->resetCloudForm();
        $this->resetValidation();
    }

    public function create(): void
    {
        $site = $this->getSite();

        $this->authorize('create', [Device::class, $site]);

        $this->resetForm();

        $this->showModal = true;
    }

    public function edit(int $deviceId): void
    {
        $site = $this->getSite();

        $device = $site->devices()->findOrFail($deviceId);

        $this->authorize('update', $device);

        $this->resetForm();

        $this->deviceId = $device->id;

        // Información general
        $this->name = $device->name;
        $this->type = $device->type;
        $this->brand = $device->brand;
        $this->model = $device->model ?? '';
        $this->serialNumber = $device->serial_number ?? '';

        // Conexión
        $this->connectionType = $device->connection_type;
        $this->gatewayId = $device->gateway_id;
        $this->cloudAccountId = $device->cloud_account_id;

        $this->host = $device->host ?? '';
        $this->localIp = $device->local_ip ?? '';

        $this->rtspPort = $device->rtsp_port;
        $this->httpPort = $device->http_port;

        // No enviar credenciales almacenadas al navegador.
        $this->username = '';
        $this->password = '';

        // Configuración adicional
        $this->channelsCount = $device->channels_count;
        $this->isActive = $device->is_active;
        $this->notes = $device->notes ?? '';

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;

        $this->resetForm();
    }

    public function updatedShowModal(bool $value): void
    {
        if (! $value) {
            $this->resetForm();
        }
    }

    public function save(): void
    {
        $site = $this->getSite();

        $device = $this->deviceId
            ? $site->devices()->findOrFail($this->deviceId)
            : null;

        if ($device) {
            $this->authorize('update', $device);
        } else {
            $this->authorize('create', [Device::class, $site]);
        }
        /*
|--------------------------------------------------------------------------
| Guardado Hik-Connect
|--------------------------------------------------------------------------
*/

        if ($device?->usesHikConnect() && ! $this->isHikConnect()) {

            throw ValidationException::withMessages([
                'connectionType' =>
                'No se permite cambiar el tipo de conexión '
                    . 'de un dispositivo Hik-Connect existente.',
            ]);
        }
        if ($this->isHikConnect()) {

            $this->saveHikConnect();

            return;
        }

        /*
|--------------------------------------------------------------------------
| Guardado EZVIZ
|--------------------------------------------------------------------------
*/

        if ($device?->usesEzviz() && ! $this->isEzviz()) {

            throw ValidationException::withMessages([
                'connectionType' =>
                'No se permite cambiar el tipo de conexión '
                    . 'de un dispositivo EZVIZ existente.',
            ]);
        }

        if ($this->isEzviz()) {

            $this->saveEzviz();

            return;
        }
        /*
        |--------------------------------------------------------------------------
        | Normalizar datos
        |--------------------------------------------------------------------------
        */

        $this->name = trim($this->name);
        $this->host = trim($this->host);
        $this->serialNumber = trim($this->serialNumber);
        $this->username = trim($this->username);
        $this->localIp = trim($this->localIp);

        $isP2p = $this->connectionType === Device::CONNECTION_P2P;
        $isAutoRegister = $this->isAutoRegister();

        $isRemote = $isP2p || $isAutoRegister;
        if ($this->connectionType !== Device::CONNECTION_VPN) {
            $this->gatewayId = null;
        }

        if ($this->gatewayId === '') {
            $this->gatewayId = null;
        }

        if ($this->type === Device::TYPE_IP_CAMERA) {
            $this->channelsCount = 1;
        }

        if ($isRemote) {
            $this->host = '';
            $this->localIp = '';
            $this->gatewayId = null;
            $this->rtspPort = 554;
            $this->httpPort = 80;
        }
        $this->validate();

        /*
        |--------------------------------------------------------------------------
        | Validar conexión P2P
        |--------------------------------------------------------------------------
        */

        if ($isRemote) {

            $username = $this->username !== ''
                ? $this->username
                : $device?->username;

            $password = $this->password !== ''
                ? $this->password
                : $device?->password;

            $errors = [];

            if (blank($username)) {
                $errors['username'] =
                    'Ingresá el usuario del dispositivo.';
            }

            if (blank($password)) {
                $errors['password'] =
                    'Ingresá la contraseña del dispositivo.';
            }

            if ($isAutoRegister) {

                if (strlen((string) $username) > 63) {

                    $errors['username'] =
                        'El usuario no puede superar los 63 bytes.';
                }

                if (strlen((string) $password) > 63) {

                    $errors['password'] =
                        'La contraseña no puede superar los 63 bytes.';
                }

                if ($device?->usesAutoRegister()) {

                    $credentialsChanged =
                        $username !== $device->username ||
                        $password !== $device->password;

                    if ($credentialsChanged && $device->is_active) {

                        $errors['password'] =
                            'Primero desactivá y sincronizá el dispositivo '
                            . 'antes de modificar sus credenciales.';
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        } else {

            /*
            |--------------------------------------------------------------------------
            | Validar conexión directa o VPN
            |--------------------------------------------------------------------------
            */

            $validIp = filter_var(
                $this->host,
                FILTER_VALIDATE_IP
            );

            $validDomain = filter_var(
                $this->host,
                FILTER_VALIDATE_DOMAIN,
                FILTER_FLAG_HOSTNAME
            );

            if (! $validIp && ! $validDomain) {
                throw ValidationException::withMessages([
                    'host' =>
                    'Ingresá una dirección IP o un dominio válido, '
                        . 'sin protocolo ni puerto.',
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validar cantidad de canales
        |--------------------------------------------------------------------------
        */

        if (
            $device
            && $device->cameras()
            ->where('channel', '>', (int) $this->channelsCount)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'channelsCount' =>
                'Existen cámaras configuradas en canales superiores.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Preparar datos
        |--------------------------------------------------------------------------
        */

        $data = [
            // Identificación
            'name' => $this->name,
            'type' => $this->type,
            'brand' => $this->brand,
            'model' => $this->model ?: null,
            'serial_number' => $this->serialNumber ?: null,

            // Conexión
            'connection_type' => $this->connectionType,
            'gateway_id' => $this->gatewayId,

            'host' => $isRemote
                ? null
                : $this->host,

            'local_ip' => $isRemote
                ? null
                : ($this->localIp ?: null),

            'rtsp_port' => (int) $this->rtspPort,
            'http_port' => (int) $this->httpPort,

            // Configuración
            'channels_count' => (int) $this->channelsCount,
            'is_active' => $this->isActive,
            'notes' => $this->notes ?: null,
        ];

        /*
        |--------------------------------------------------------------------------
        | Credenciales
        |--------------------------------------------------------------------------
        |
        | En edición, dejar los campos vacíos conserva los valores
        | existentes. El modelo se encarga de encriptarlos.
        |
        */

        if ($this->username !== '') {
            $data['username'] = $this->username;
        }

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        /*
        |--------------------------------------------------------------------------
        | Actualizar dispositivo existente
        |--------------------------------------------------------------------------
        */

        if ($device) {

            // Protección temporal hasta implementar
            // la administración de contenedores P2P.
            if ($device->p2p_container_name) {
                throw ValidationException::withMessages([
                    'connectionType' =>
                    'El dispositivo tiene un túnel P2P asignado. '
                        . 'Primero debe detenerse y liberarse la conexión.',
                ]);
            }

            // Evitar dejar streams anteriores activos al pasar a P2P.
            // Se habilitará cuando implementemos DeviceSyncService para P2P.
            if (
                $isP2p
                && ! $device->usesP2p()
                && $device->cameras()->exists()
            ) {
                throw ValidationException::withMessages([
                    'connectionType' =>
                    'Este dispositivo ya tiene cámaras configuradas. '
                        . 'La migración de conexiones existentes a P2P '
                        . 'todavía no está disponible.',
                ]);
            }

            /*
|--------------------------------------------------------------------------
| Migrar dispositivo a Registro activo
|--------------------------------------------------------------------------
*/

            if (
                $isAutoRegister
                && ! $device->usesAutoRegister()
            ) {
                app(DeviceSyncService::class)
                    ->validateAutoRegisterMigration($device);
            }

            /*
|--------------------------------------------------------------------------
| Proteger cambio desde Registro activo
|--------------------------------------------------------------------------
*/

            if (
                $device->usesAutoRegister()
                && (
                    ! $isAutoRegister
                    || $device->brand !== $this->brand
                )
            ) {
                throw ValidationException::withMessages([
                    'connectionType' =>
                    'El cambio desde Registro activo hacia otra conexión '
                        . 'todavía no está disponible.',
                ]);
            }

            $device->fill($data);

            $connectionChanged = $device->isDirty([
                'host',
                'local_ip',
                'rtsp_port',
                'http_port',
                'gateway_id',
                'connection_type',
                'serial_number',
                'username',
                'password',
                'brand',
                'type',
            ]);

            if ($connectionChanged) {

                // Estado general
                $device->status = Device::STATUS_UNKNOWN;
                $device->last_checked_at = null;
                $device->last_error = null;

                // Estado P2P
                $device->p2p_status = Device::P2P_DISCONNECTED;
                $device->p2p_last_error = null;
                $device->p2p_last_checked_at = null;
            }

            if ($connectionChanged || ! $device->is_active) {
                $device->p2p_desired_connected = false;
            }

            $device->save();

            $message = 'Dispositivo actualizado correctamente.';
        } else {

            /*
            |--------------------------------------------------------------------------
            | Crear dispositivo
            |--------------------------------------------------------------------------
            */

            $device = $site->devices()->create(
                array_merge($data, [
                    'status' => Device::STATUS_UNKNOWN,
                    'p2p_status' => Device::P2P_DISCONNECTED,
                ])
            );

            $message = 'Dispositivo agregado correctamente.';
        }

        /*
        |--------------------------------------------------------------------------
        | Dispositivos P2P
        |--------------------------------------------------------------------------
        |
        | Por ahora guardamos la configuración sin iniciar el túnel.
        | La sincronización de cámaras se realizará después de
        | establecer la conexión P2P.
        |
        */

        /*
|--------------------------------------------------------------------------
| Sincronizar dispositivo Registro activo
|--------------------------------------------------------------------------
*/

        if ($device->usesAutoRegister()) {

            try {

                app(DeviceSyncService::class)->sync($device);

                $message .= ' Cámaras sincronizadas con MediaMTX.';

                $message .= ' ID de registro activo: '
                    . $device->auto_register_id
                    . '.';
            } catch (Throwable $exception) {

                $device->update([
                    'status' => Device::STATUS_UNKNOWN,
                    'last_error' =>
                    'Error de sincronización de Registro activo.',
                ]);

                $this->dispatch('devices-updated');

                $this->password = '';
                $this->username = '';

                $this->deviceId = $device->id;

                $this->addError(
                    'connectionType',
                    'El dispositivo fue guardado, pero no se pudieron '
                        . 'sincronizar todas sus cámaras con MediaMTX. '
                        . 'Podés volver a guardar para reintentar.'
                );

                return;
            }

            $this->closeModal();

            $this->dispatch('devices-updated');

            session()->flash('device-success', $message);

            return;
        }
        if ($device->usesP2p()) {

            $message .= ' Utilizá el botón Conectar P2P para iniciar la conexión.';

            $this->closeModal();

            $this->dispatch('devices-updated');

            session()->flash('device-success', $message);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Sincronización con MediaMTX
        |--------------------------------------------------------------------------
        |
        | Mantener el comportamiento original para conexiones
        | directas y VPN.
        |
        */

        try {

            app(DeviceSyncService::class)->sync($device);

            $message .= ' Cámaras sincronizadas con MediaMTX.';
        } catch (Throwable $exception) {

            $device->update([
                'status' => Device::STATUS_UNKNOWN,
                'last_error' =>
                'Error de sincronización con MediaMTX.',
            ]);

            $this->dispatch('devices-updated');

            $this->password = '';
            $this->username = '';

            $this->deviceId = $device->id;

            $this->addError(
                'host',
                'El dispositivo fue guardado, pero no se pudieron '
                    . 'sincronizar sus cámaras con MediaMTX. '
                    . 'Podés volver a guardar para reintentar.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Finalizar
        |--------------------------------------------------------------------------
        */

        $this->closeModal();

        $this->dispatch('devices-updated');

        session()->flash('device-success', $message);
    }
}
