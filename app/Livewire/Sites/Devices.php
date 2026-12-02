<?php

namespace App\Livewire\Sites;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use App\Services\Cameras\DeviceSyncService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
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

class Devices extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Locked]
    public ?int $siteId = null;

    #[Locked]
    public ?int $deviceId = null;

    public string $search = '';
    public string $filterType = '';
    public string $filterStatus = '';

    public bool $showModal = false;

    /*
    |--------------------------------------------------------------------------
    | Formulario
    |--------------------------------------------------------------------------
    */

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

    public bool $showDeleteModal = false;

    #[\Livewire\Attributes\Locked]
    public ?int $deleteDeviceId = null;

    public string $deleteDeviceName = '';

    /*
|--------------------------------------------------------------------------
| Hik-Connect
|--------------------------------------------------------------------------
*/

    public $cloudAccountId = null;

    public bool $newCloudAccount = false;

    public string $cloudAccountName = '';

    public string $cloudUsername = '';

    public string $cloudPassword = '';

    #[Locked]
    public array $cloudDevices = [];

    #[Locked]
    public array $cloudChannels = [];

    public array $selectedChannels = [];
    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(Site $site): void
    {
        $this->authorize('viewAny', [Device::class, $site]);

        $this->siteId = $site->id;
    }

    protected function getSite(): Site
    {
        abort_if($this->siteId === null, 404);

        $site = Site::findOrFail($this->siteId);

        $this->authorize('viewAny', [Device::class, $site]);

        return $site;
    }

    /*
    |--------------------------------------------------------------------------
    | Filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSearch(): void
    {
        $this->resetPage('devicesPage');
    }

    public function updatedFilterType(): void
    {
        $this->resetPage('devicesPage');
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage('devicesPage');
    }

    /*
    |--------------------------------------------------------------------------
    | Campos reactivos
    |--------------------------------------------------------------------------
    */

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


    /*
|--------------------------------------------------------------------------
| Detectar conexión Hik-Connect
|--------------------------------------------------------------------------
*/

    public function isHikConnect(): bool
    {
        return $this->brand === Device::BRAND_HIKVISION
            && $this->connectionType === Device::CONNECTION_P2P;
    }

    public function isAutoRegister(): bool
    {
        return $this->brand === Device::BRAND_DAHUA
            && $this->connectionType === Device::CONNECTION_AUTO_REGISTER;
    }

    /*
|--------------------------------------------------------------------------
| Cuentas disponibles
|--------------------------------------------------------------------------
*/

    #[Computed]
    public function cloudAccounts()
    {
        if (! auth()->user()->isSuperAdmin()) {
            return collect();
        }

        return CloudAccount::query()
            ->hikConnect()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /*
|--------------------------------------------------------------------------
| Autorizar administración Hik-Connect
|--------------------------------------------------------------------------
*/

    protected function authorizeHikConnect(): void
    {
        abort_unless(
            auth()->user()->isSuperAdmin(),
            403
        );

        $site = $this->getSite();

        if ($this->deviceId) {

            $device = $site->devices()
                ->findOrFail($this->deviceId);

            $this->authorize('update', $device);
        } else {

            $this->authorize('create', [
                Device::class,
                $site,
            ]);
        }
    }

    /*
|--------------------------------------------------------------------------
| Limpiar formulario cloud
|--------------------------------------------------------------------------
*/

    protected function resetCloudForm(): void
    {
        $this->reset([
            'cloudAccountId',
            'newCloudAccount',
            'cloudAccountName',
            'cloudUsername',
            'cloudPassword',
            'cloudDevices',
            'cloudChannels',
            'selectedChannels',
        ]);
    }

    /*
|--------------------------------------------------------------------------
| Limpiar dispositivos encontrados
|--------------------------------------------------------------------------
*/

    protected function resetCloudDevices(): void
    {
        $this->cloudDevices = [];
        $this->cloudChannels = [];
        $this->selectedChannels = [];
        $this->serialNumber = '';
    }

    /*
|--------------------------------------------------------------------------
| Cambiar cuenta seleccionada
|--------------------------------------------------------------------------
*/

    public function updatedCloudAccountId(): void
    {
        $this->resetCloudDevices();

        $this->resetValidation();
    }

    /*
|--------------------------------------------------------------------------
| Mostrar formulario de nueva cuenta
|--------------------------------------------------------------------------
*/

    public function toggleNewCloudAccount(): void
    {
        $this->authorizeHikConnect();

        $this->newCloudAccount = ! $this->newCloudAccount;

        $this->cloudAccountId = null;

        $this->reset([
            'cloudAccountName',
            'cloudUsername',
            'cloudPassword',
        ]);

        $this->resetCloudDevices();

        $this->resetValidation();
    }

    /*
|--------------------------------------------------------------------------
| Obtener cuenta seleccionada
|--------------------------------------------------------------------------
*/

    protected function getCloudAccount(): CloudAccount
    {
        $this->authorizeHikConnect();

        $account = CloudAccount::query()
            ->hikConnect()
            ->active()
            ->find($this->cloudAccountId);

        if (! $account) {
            throw ValidationException::withMessages([
                'cloudAccountId' =>
                'Seleccioná una cuenta Hik-Connect válida.',
            ]);
        }

        return $account;
    }

    /*
|--------------------------------------------------------------------------
| Consultar dispositivos Hik-Connect
|--------------------------------------------------------------------------
*/

    public function loadCloudDevices(): void
    {
        $this->authorizeHikConnect();

        abort_unless($this->isHikConnect(), 422);

        // La importación se utiliza para dispositivos nuevos.
        abort_if($this->deviceId !== null, 422);

        $this->resetCloudDevices();

        $this->resetValidation();

        $service = app(HikConnectImportService::class);

        if ($this->newCloudAccount) {

            $this->validate([
                'cloudAccountName' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudUsername' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'cloudPassword' => [
                    'required',
                    'string',
                    'max:255',
                ],
            ]);

            $account = new CloudAccount([
                'name' => trim($this->cloudAccountName),
                'provider' => CloudAccount::PROVIDER_HIKCONNECT,
                'username' => trim($this->cloudUsername),
                'password' => $this->cloudPassword,
                'is_active' => true,
            ]);

            try {

                $this->cloudDevices = $service
                    ->listDevices($account);

                $account->save();

                $this->cloudAccountId = $account->id;

                $this->newCloudAccount = false;

                $this->reset([
                    'cloudAccountName',
                    'cloudUsername',
                    'cloudPassword',
                ]);

                unset($this->cloudAccounts);
            } catch (Throwable $exception) {

                $this->cloudPassword = '';

                $this->addError(
                    'cloudAccountId',
                    'No se pudo conectar con Hik-Connect. '
                        . 'Revisá las credenciales y la disponibilidad del servicio.'
                );

                return;
            }
        } else {

            $account = $this->getCloudAccount();

            try {

                $this->cloudDevices = $service
                    ->listDevices($account);
            } catch (Throwable $exception) {

                $this->addError(
                    'cloudAccountId',
                    'No se pudieron consultar los dispositivos de la cuenta.'
                );

                return;
            }
        }

        if (empty($this->cloudDevices)) {

            $this->addError(
                'cloudAccountId',
                'No se encontraron dispositivos en esta cuenta.'
            );
        }
    }

    /*
|--------------------------------------------------------------------------
| Seleccionar dispositivo remoto
|--------------------------------------------------------------------------
*/

    public function updatedSerialNumber(): void
    {
        if (! $this->isHikConnect() || $this->deviceId) {
            return;
        }

        $this->authorizeHikConnect();

        $this->cloudChannels = [];

        $this->selectedChannels = [];

        $device = collect($this->cloudDevices)
            ->firstWhere('serial', $this->serialNumber);

        if (! $device) {
            return;
        }

        $this->name = $device['name']
            ?: $this->serialNumber;

        $this->cloudChannels = collect(
            $device['channels'] ?? []
        )
            ->filter(
                fn($channel) =>
                isset($channel['channel'])
                    && (int) $channel['channel'] >= 1
                    && (int) $channel['channel'] <= 256
            )
            ->values()
            ->all();

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();

        $this->channelsCount = max(
            1,
            (int) collect($this->cloudChannels)->max('channel')
        );

        if (
            count($this->cloudChannels) > 1
            || $this->channelsCount > 1
        ) {
            if ($this->type === Device::TYPE_IP_CAMERA) {
                $this->type = Device::TYPE_DVR;
            }
        }

        $this->resetValidation([
            'serialNumber',
            'selectedChannels',
            'name',
        ]);
    }

    /*
|--------------------------------------------------------------------------
| Seleccionar todos los canales
|--------------------------------------------------------------------------
*/

    public function selectAllCloudChannels(): void
    {
        $this->authorizeHikConnect();

        $this->selectedChannels = collect(
            $this->cloudChannels
        )
            ->pluck('channel')
            ->map(fn($channel) => (string) $channel)
            ->all();
    }

    /*
|--------------------------------------------------------------------------
| Deseleccionar todos los canales
|--------------------------------------------------------------------------
*/

    public function clearCloudChannels(): void
    {
        $this->authorizeHikConnect();

        $this->selectedChannels = [];
    }

    /*
|--------------------------------------------------------------------------
| Guardar dispositivo Hik-Connect
|--------------------------------------------------------------------------
*/

    protected function saveHikConnect(): void
    {
        $this->authorizeHikConnect();

        $site = $this->getSite();

        /*
    |--------------------------------------------------------------------------
    | Editar dispositivo existente
    |--------------------------------------------------------------------------
    */

        if ($this->deviceId) {

            $device = $site->devices()
                ->findOrFail($this->deviceId);

            $this->authorize('update', $device);

            if (! $device->usesHikConnect()) {

                throw ValidationException::withMessages([
                    'connectionType' =>
                    'No se permite convertir un dispositivo existente '
                        . 'a Hik-Connect.',
                ]);
            }

            $this->validate([
                'name' => 'required|string|max:255',
                'model' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:5000',
            ]);

            $device->update([
                'name' => trim($this->name),
                'model' => $this->model ?: null,
                'notes' => $this->notes ?: null,
            ]);

            $this->closeModal();

            $this->dispatch('devices-updated');

            session()->flash(
                'device-success',
                'Dispositivo Hik-Connect actualizado correctamente.'
            );

            return;
        }

        /*
    |--------------------------------------------------------------------------
    | Validar importación
    |--------------------------------------------------------------------------
    */

        $this->validate([
            'cloudAccountId' => 'required|integer',

            'serialNumber' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9-]+$/',
            ],

            'name' => 'required|string|max:255',

            'type' => [
                'required',
                Rule::in([
                    Device::TYPE_DVR,
                    Device::TYPE_NVR,
                    Device::TYPE_IP_CAMERA,
                ]),
            ],

            'model' => 'nullable|string|max:255',

            'selectedChannels' => [
                'required',
                'array',
                'min:1',
                'max:256',
            ],

            'selectedChannels.*' => [
                'required',
                'integer',
                'min:1',
                'max:256',
                'distinct',
            ],

            'isActive' => 'boolean',

            'notes' => 'nullable|string|max:5000',
        ]);

        $account = $this->getCloudAccount();

        /*
    |--------------------------------------------------------------------------
    | Importar dispositivo
    |--------------------------------------------------------------------------
    */

        try {

            $device = app(HikConnectImportService::class)
                ->import(
                    site: $site,
                    account: $account,
                    serial: $this->serialNumber,
                    selectedChannels: $this->selectedChannels,
                    data: [
                        'name' => trim($this->name),
                        'type' => $this->type,
                        'model' => $this->model ?: null,
                        'is_active' => $this->isActive,
                        'notes' => $this->notes ?: null,
                    ]
                );
        } catch (ValidationException $exception) {

            throw $exception;
        } catch (Throwable $exception) {

            $this->addError(
                'serialNumber',
                'No se pudo importar el dispositivo Hik-Connect.'
            );

            return;
        }

        $camerasCount = $device->cameras()->count();

        $this->closeModal();

        $this->dispatch('devices-updated');

        session()->flash(
            'device-success',
            "Dispositivo importado correctamente. "
                . "Se agregaron {$camerasCount} cámaras."
        );
    }
    /*
    |--------------------------------------------------------------------------
    | Validaciones
    |--------------------------------------------------------------------------
    */

    protected function rules(): array
    {
        $isP2p = $this->connectionType === Device::CONNECTION_P2P;
        $isAutoRegister = $this->isAutoRegister();

        $isRemote = $isP2p || $isAutoRegister;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'type' => [
                'required',
                Rule::in([
                    Device::TYPE_DVR,
                    Device::TYPE_NVR,
                    Device::TYPE_IP_CAMERA,
                ]),
            ],

            'brand' => [
                'required',
                Rule::in([
                    Device::BRAND_HIKVISION,
                    Device::BRAND_DAHUA,
                    Device::BRAND_EZVIZ,
                    Device::BRAND_GENERIC,
                ]),
            ],

            'model' => [
                'nullable',
                'string',
                'max:255',
            ],

            'serialNumber' => [
                $isP2p ? 'required' : 'nullable',
                'string',
                'max:255',
            ],

            'connectionType' => [
                'required',

                Rule::in(
                    $this->brand === Device::BRAND_DAHUA
                        ? [
                            Device::CONNECTION_DIRECT,
                            Device::CONNECTION_VPN,
                            Device::CONNECTION_P2P,
                            Device::CONNECTION_AUTO_REGISTER,
                        ]
                        : [
                            Device::CONNECTION_DIRECT,
                            Device::CONNECTION_VPN,
                        ]
                ),
            ],

            'gatewayId' => [
                'nullable',
                'integer',

                Rule::exists('gateways', 'id')
                    ->where('site_id', $this->siteId)
                    ->whereNull('deleted_at'),
            ],

            'host' => [
                $isRemote ? 'nullable' : 'required',
                'string',
                'max:255',
            ],

            'localIp' => [
                'nullable',
                'ip',
            ],

            'rtspPort' => [
                $isRemote ? 'nullable' : 'required',
                'integer',
                'min:1',
                'max:65535',
            ],

            'httpPort' => [
                $isRemote ? 'nullable' : 'required',
                'integer',
                'min:1',
                'max:65535',
            ],

            'username' => [
                'nullable',
                'string',
                'max:255',
            ],

            'password' => [
                'nullable',
                'string',
                'max:255',
            ],

            'channelsCount' => [
                'required',
                'integer',
                'min:1',
                'max:256',
            ],

            'isActive' => [
                'boolean',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'type' => 'tipo de dispositivo',
            'brand' => 'fabricante',
            'model' => 'modelo',
            'serialNumber' => 'número de serie',
            'connectionType' => 'tipo de conexión',
            'gatewayId' => 'gateway',
            'host' => 'host',
            'localIp' => 'IP local',
            'rtspPort' => 'puerto RTSP',
            'httpPort' => 'puerto HTTP',
            'username' => 'usuario',
            'password' => 'contraseña',
            'channelsCount' => 'cantidad de canales',
            'notes' => 'observaciones',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Formulario
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | Guardar
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | Administración de conexiones P2P
    |--------------------------------------------------------------------------
    */

    protected function getP2pDevice(int $deviceId): Device
    {
        $site = $this->getSite();

        $device = $site->devices()->findOrFail($deviceId);

        $this->authorize('update', $device);

        if (! $device->usesP2p()) {
            throw ValidationException::withMessages([
                'p2p' => 'El dispositivo no utiliza conexión P2P.',
            ]);
        }

        if (! $device->supportsP2p()) {
            throw ValidationException::withMessages([
                'p2p' => 'El fabricante no es compatible con P2P.',
            ]);
        }

        return $device;
    }

    /*
    |--------------------------------------------------------------------------
    | Conectar dispositivo
    |--------------------------------------------------------------------------
    */

    public function connectP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        if (! $device->isP2pConfigured()) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene la configuración P2P completa.'
            );

            return;
        }

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'El dispositivo ya está intentando conectarse.'
            );

            return;
        }

        $device->requestP2pConnection();

        ConnectP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de conexión P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | Desconectar dispositivo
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

        $this->dispatch('devices-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | Reiniciar conexión
    |--------------------------------------------------------------------------
    */

    public function restartP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active) {

            session()->flash(
                'device-error',
                'El dispositivo está desactivado.'
            );

            return;
        }

        if (! $device->isP2pConfigured()) {

            session()->flash(
                'device-error',
                'La configuración P2P está incompleta.'
            );

            return;
        }

        if ($device->isP2pConnecting()) {

            session()->flash(
                'device-error',
                'Hay una conexión P2P en proceso.'
            );

            return;
        }

        $device->requestP2pConnection();

        RestartP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Solicitud de reinicio P2P enviada.'
        );

        $this->dispatch('devices-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar estado P2P
    |--------------------------------------------------------------------------
    */

    public function checkP2p(int $deviceId): void
    {
        $device = $this->getP2pDevice($deviceId);

        if (! config('p2p.enabled')) {

            session()->flash(
                'device-error',
                'El servicio P2P está deshabilitado.'
            );

            return;
        }

        if (! $device->is_active || ! $device->isP2pConnected()) {

            session()->flash(
                'device-error',
                'El dispositivo no tiene una conexión P2P activa.'
            );

            return;
        }

        CheckP2pDeviceJob::dispatch($device->id);

        session()->flash(
            'device-success',
            'Comprobación de conexión P2P solicitada.'
        );

        $this->dispatch('devices-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | Actualizar interfaz
    |--------------------------------------------------------------------------
    */

    public function refreshDeviceStatus(): void
    {
        $this->getSite();
    }

    public function refreshP2pStatus(): void
    {
        $this->refreshDeviceStatus();
    }

    /*
|--------------------------------------------------------------------------
| Eliminar dispositivo
|--------------------------------------------------------------------------
*/

    public function confirmDelete(int $deviceId): void
    {
        $site = $this->getSite();

        $device = $site->devices()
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

        $site = $this->getSite();

        $device = $site->devices()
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
                'No se pudo eliminar el dispositivo: '
                    . $exception->getMessage()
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
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $site = $this->getSite();

        $query = $site->devices()
            ->with('gateway')
            ->withCount('cameras');

        $search = trim($this->search);

        if ($search !== '') {

            $query->where(function ($query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('host', 'like', "%{$search}%");
            });
        }

        if ($this->filterType !== '') {
            $query->where('type', $this->filterType);
        }

        if ($this->filterStatus !== '') {
            $query->where('status', $this->filterStatus);
        }

        $devices = $query
            ->orderBy('name')
            ->paginate(10, ['*'], 'devicesPage');

        $gateways = collect();

        if (auth()->user()->can('create', [Device::class, $site])) {

            $gateways = Gateway::forSite($site->id)
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                    'is_active',
                ]);
        }

        return view('livewire.sites.devices', [
            'site' => $site,
            'devices' => $devices,
            'gateways' => $gateways,
        ]);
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

    protected function getAutoRegisterDevice(
        int $deviceId
    ): Device {

        $site = $this->getSite();

        $device = $site->devices()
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

            $message = $device->isOnline()
                ? 'Dispositivo conectado correctamente.'
                : 'Dispositivo autorizado. Esperando conexión del DVR.';

            session()->flash(
                'device-success',
                $message
            );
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
| Consultar estado Registro activo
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

            $message = match ($response['status'] ?? null) {

                'online' => 'El dispositivo está conectado.',

                'waiting' => 'Esperando conexión del DVR.',

                'connecting' => 'El DVR está intentando conectarse.',

                'offline' => 'El dispositivo está desconectado.',

                'error' => 'El SDK informó un error de conexión.',

                default => 'Estado del dispositivo desconocido.',
            };

            session()->flash(
                ($response['status'] ?? null) === 'error'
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
}
