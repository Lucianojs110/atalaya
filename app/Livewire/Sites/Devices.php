<?php

namespace App\Livewire\Sites;

use App\Models\Device;
use App\Models\Gateway;
use App\Models\Site;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use App\Services\Cameras\DeviceSyncService;
use Throwable;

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

    public function updatedType(): void
    {
        if ($this->type === Device::TYPE_IP_CAMERA) {
            $this->channelsCount = 1;
        }
    }

    public function updatedConnectionType(): void
    {
        if ($this->connectionType === Device::CONNECTION_DIRECT) {
            $this->gatewayId = null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones
    |--------------------------------------------------------------------------
    */

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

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

            'model' => ['nullable', 'string', 'max:255'],

            'connectionType' => [
                'required',
                Rule::in([
                    Device::CONNECTION_DIRECT,
                    Device::CONNECTION_VPN,
                ]),
            ],

            'gatewayId' => [
                'nullable',
                'integer',
                Rule::exists('gateways', 'id')
                    ->where('site_id', $this->siteId)
                    ->whereNull('deleted_at'),
            ],

            'host' => ['required', 'string', 'max:255'],

            'localIp' => ['nullable', 'ip'],

            'rtspPort' => ['required', 'integer', 'min:1', 'max:65535'],

            'httpPort' => ['required', 'integer', 'min:1', 'max:65535'],

            'username' => ['nullable', 'string', 'max:255'],

            'password' => ['nullable', 'string', 'max:255'],

            'channelsCount' => [
                'required',
                'integer',
                'min:1',
                'max:256',
            ],

            'isActive' => ['boolean'],

            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'type' => 'tipo de dispositivo',
            'brand' => 'fabricante',
            'model' => 'modelo',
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

        $this->name = $device->name;
        $this->type = $device->type;
        $this->brand = $device->brand;
        $this->model = $device->model ?? '';

        $this->connectionType = $device->connection_type;
        $this->gatewayId = $device->gateway_id;

        $this->host = $device->host;
        $this->localIp = $device->local_ip ?? '';

        $this->rtspPort = $device->rtsp_port;
        $this->httpPort = $device->http_port;

        // No enviar credenciales almacenadas al navegador.
        $this->username = '';
        $this->password = '';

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

        $this->name = trim($this->name);
        $this->host = trim($this->host);

        if ($this->connectionType === Device::CONNECTION_DIRECT) {
            $this->gatewayId = null;
        }

        if ($this->gatewayId === '') {
            $this->gatewayId = null;
        }

        if ($this->type === Device::TYPE_IP_CAMERA) {
            $this->channelsCount = 1;
        }

        $this->validate();

        // El host debe ser una IP o un dominio, no una URL RTSP.
        $validIp = filter_var($this->host, FILTER_VALIDATE_IP);

        $validDomain = filter_var(
            $this->host,
            FILTER_VALIDATE_DOMAIN,
            FILTER_FLAG_HOSTNAME
        );

        if (! $validIp && ! $validDomain) {
            throw ValidationException::withMessages([
                'host' => 'Ingresá una dirección IP o un dominio válido, sin protocolo ni puerto.',
            ]);
        }

        // Evitar reducir canales si existen cámaras configuradas.
        if (
            $device && $device->cameras()
            ->where('channel', '>', (int) $this->channelsCount)
            ->exists()
        ) {

            throw ValidationException::withMessages([
                'channelsCount' => 'Existen cámaras configuradas en canales superiores.',
            ]);
        }

        $data = [
            'name' => $this->name,
            'type' => $this->type,
            'brand' => $this->brand,
            'model' => $this->model ?: null,

            'connection_type' => $this->connectionType,
            'gateway_id' => $this->gatewayId,

            'host' => $this->host,
            'local_ip' => $this->localIp ?: null,

            'rtsp_port' => (int) $this->rtspPort,
            'http_port' => (int) $this->httpPort,

            'channels_count' => (int) $this->channelsCount,
            'is_active' => $this->isActive,

            'notes' => $this->notes ?: null,
        ];

        // En edición, dejar vacío conserva el valor existente.
        if ($this->username !== '') {
            $data['username'] = $this->username;
        }

        if ($this->password !== '') {
            $data['password'] = $this->password;
        }

        if ($device) {

            $device->fill($data);

            // Si cambia la conexión, debe comprobarse nuevamente.
            if ($device->isDirty([
                'host',
                'local_ip',
                'rtsp_port',
                'http_port',
                'gateway_id',
                'connection_type',
                'username',
                'password',
                'brand',
                'type',
            ])) {
                $device->status = Device::STATUS_UNKNOWN;
                $device->last_checked_at = null;
                $device->last_error = null;
            }

            $device->save();

            $message = 'Dispositivo actualizado correctamente.';
        } else {

            $device = $site->devices()->create(array_merge($data, [
                'status' => Device::STATUS_UNKNOWN,
            ]));

            $message = 'Dispositivo agregado correctamente.';
        }

        try {

            app(DeviceSyncService::class)->sync($device);

            $message .= ' Cámaras sincronizadas con MediaMTX.';
        } catch (Throwable $exception) {

            $device->update([
                'status' => Device::STATUS_UNKNOWN,
                'last_error' => 'Error de sincronización con MediaMTX.',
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

        $this->closeModal();

        $this->dispatch('devices-updated');

        session()->flash('device-success', $message);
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

        if ($this->search !== '') {

            $search = trim($this->search);

            $query->where(function ($query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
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
                ->get(['id', 'name', 'is_active']);
        }

        return view('livewire.sites.devices', [
            'site' => $site,
            'devices' => $devices,
            'gateways' => $gateways,
        ]);
    }
}
