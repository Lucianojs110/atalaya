<?php

namespace App\Livewire\Settings;

use App\Models\StorageLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Storage extends Component
{
    public bool $showModal = false;

    #[Locked]
    public ?int $storageId = null;

    public string $name = '';
    public string $driver = 'local';
    public string $disk = 'local';
    public string $rootPath = '';
    public string $bucket = '';
    public string $region = 'auto';
    public string $endpoint = '';
    public string $accessKey = '';
    public string $secretKey = '';

    public bool $isDefault = false;
    public bool $isActive = true;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('storage_locations', 'name')
                    ->ignore($this->storageId),
            ],

            'driver' => [
                'required',
                Rule::in(['local', 's3']),
            ],

            'disk' => ['required', 'string', 'max:255'],

            'rootPath' => [
                Rule::requiredIf($this->driver === 'local'),
                'nullable',
                'string',
                'max:255',
            ],

            'bucket' => [
                Rule::requiredIf($this->driver === 's3'),
                'nullable',
                'string',
                'max:255',
            ],

            'region' => [
                Rule::requiredIf($this->driver === 's3'),
                'nullable',
                'string',
                'max:255',
            ],

            'endpoint' => [
                'nullable',
                'url:https',
                'max:255',
            ],

            'accessKey' => ['nullable', 'string', 'max:2048'],
            'secretKey' => ['nullable', 'string', 'max:2048'],

            'isDefault' => ['boolean'],
            'isActive' => ['boolean'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'driver' => 'tipo de almacenamiento',
            'disk' => 'disco',
            'rootPath' => 'directorio',
            'bucket' => 'bucket',
            'region' => 'región',
            'endpoint' => 'endpoint',
            'accessKey' => 'clave de acceso',
            'secretKey' => 'clave secreta',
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
            'storageId',
            'name',
            'driver',
            'disk',
            'rootPath',
            'bucket',
            'region',
            'endpoint',
            'accessKey',
            'secretKey',
            'isDefault',
            'isActive',
        ]);

        $this->resetValidation();
    }

    public function updatedDriver(): void
    {
        $this->disk = $this->driver === 'local'
            ? 'local'
            : 's3';
    }

    public function create(): void
    {
        $this->resetForm();

        $this->rootPath = storage_path('app/private/recordings');

        $this->isDefault = ! StorageLocation::query()
            ->active()
            ->default()
            ->exists();

        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $location = StorageLocation::findOrFail($id);

        $this->resetForm();

        $this->storageId = $location->id;
        $this->name = $location->name;
        $this->driver = $location->driver;
        $this->disk = $location->disk ?? $location->driver;

        $this->rootPath = $location->root_path ?? '';
        $this->bucket = $location->bucket ?? '';
        $this->region = $location->region ?? 'auto';
        $this->endpoint = $location->endpoint ?? '';

        // Nunca enviar las credenciales existentes al navegador.
        $this->accessKey = '';
        $this->secretKey = '';

        $this->isDefault = $location->is_default;
        $this->isActive = $location->is_active;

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
        $this->name = trim($this->name);
        $this->rootPath = trim($this->rootPath);
        $this->bucket = trim($this->bucket);
        $this->endpoint = trim($this->endpoint);

        $this->validate();

        $location = $this->storageId
            ? StorageLocation::findOrFail($this->storageId)
            : new StorageLocation();

        $isEditing = $location->exists;

        if ($this->isDefault && ! $this->isActive) {
            $this->addError(
                'isActive',
                'El almacenamiento predeterminado debe estar activo.'
            );

            return;
        }

        if (
            $location->exists && $location->is_default
            && (! $this->isDefault || ! $this->isActive)
        ) {
            $this->addError(
                'isDefault',
                'Primero establecé otro almacenamiento como predeterminado.'
            );

            return;
        }

        if ($this->driver === 's3') {
            $hasStoredCredentials = $location->exists
                && $location->driver === 's3'
                && filled($location->access_key)
                && filled($location->secret_key);

            if (
                ! $hasStoredCredentials
                || $this->accessKey !== ''
                || $this->secretKey !== ''
            ) {

                $this->validate([
                    'accessKey' => ['required', 'string', 'max:2048'],
                    'secretKey' => ['required', 'string', 'max:2048'],
                ]);
            }
        }

        // Evitar modificar el destino físico de archivos existentes.
        $hasReferences = $location->exists && (
            $location->recordings()->exists()
            || $location->recordingPolicies()->exists()
            || $location->recordingJobs()->exists()
        );

        $data = [
            'name' => $this->name,
            'driver' => $this->driver,
            'disk' => $this->disk,

            'root_path' => $this->rootPath ?: null,

            'bucket' => $this->driver === 's3'
                ? $this->bucket
                : null,

            'region' => $this->driver === 's3'
                ? $this->region
                : null,

            'endpoint' => $this->driver === 's3'
                ? ($this->endpoint ?: null)
                : null,

            'is_default' => $this->isDefault,
            'is_active' => $this->isActive,
        ];

        $location->fill($data);

        if ($hasReferences && $location->isDirty([
            'driver',
            'disk',
            'root_path',
            'bucket',
            'region',
            'endpoint',
        ])) {
            $this->addError(
                'driver',
                'Este destino tiene registros asociados. Creá un nuevo almacenamiento para cambiar su ubicación.'
            );

            return;
        }

        if ($this->driver === 'local') {
            $location->access_key = null;
            $location->secret_key = null;
        } else {
            if ($this->accessKey !== '') {
                $location->access_key = $this->accessKey;
            }

            if ($this->secretKey !== '') {
                $location->secret_key = $this->secretKey;
            }
        }

        if (! $location->exists || $location->isDirty([
            'driver',
            'disk',
            'root_path',
            'bucket',
            'region',
            'endpoint',
            'access_key',
            'secret_key',
        ])) {
            $location->status = StorageLocation::STATUS_UNKNOWN;
            $location->last_checked_at = null;
            $location->last_error = null;
            $location->capacity_bytes = null;
            $location->used_bytes = 0;
            $location->available_bytes = null;
        }

        DB::transaction(function () use ($location) {
            if ($this->isDefault) {
                StorageLocation::query()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $location->save();
        });

        $this->closeModal();

        session()->flash(
            'storage-success',
            $isEditing
                ? 'Almacenamiento actualizado correctamente.'
                : 'Almacenamiento agregado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Predeterminado
    |--------------------------------------------------------------------------
    */

    public function setDefault(int $id): void
    {
        $location = StorageLocation::findOrFail($id);

        if (! $location->is_active) {
            session()->flash(
                'storage-error',
                'El almacenamiento debe estar activo.'
            );

            return;
        }

        DB::transaction(function () use ($location) {
            StorageLocation::query()
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $location->update([
                'is_default' => true,
            ]);
        });

        session()->flash(
            'storage-success',
            'Almacenamiento predeterminado actualizado.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Activar / desactivar
    |--------------------------------------------------------------------------
    */

    public function toggleActive(int $id): void
    {
        $location = StorageLocation::findOrFail($id);

        if ($location->is_default) {
            session()->flash(
                'storage-error',
                'No podés desactivar el almacenamiento predeterminado.'
            );

            return;
        }

        $location->update([
            'is_active' => ! $location->is_active,
        ]);

        session()->flash(
            'storage-success',
            'Estado actualizado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar almacenamiento
    |--------------------------------------------------------------------------
    */

    public function checkConnection(int $id): void
    {
        $location = StorageLocation::findOrFail($id);

        if (! $location->is_active) {
            session()->flash(
                'storage-error',
                'El almacenamiento está inactivo.'
            );

            return;
        }

        if ($location->driver !== 'local') {
            session()->flash(
                'storage-error',
                'La comprobación S3 todavía no está implementada.'
            );

            return;
        }

        try {
            $path = $location->root_path;

            if (! $path || ! is_dir($path)) {
                throw new \RuntimeException(
                    'El directorio no existe.'
                );
            }

            if (! is_readable($path) || ! is_writable($path)) {
                throw new \RuntimeException(
                    'El directorio no tiene permisos de lectura y escritura.'
                );
            }

            $capacity = disk_total_space($path);
            $available = disk_free_space($path);

            if ($capacity === false || $available === false) {
                throw new \RuntimeException(
                    'No se pudo consultar el espacio disponible.'
                );
            }

            $location->update([
                'capacity_bytes' => (int) $capacity,
                'available_bytes' => (int) $available,
                'used_bytes' => (int) ($capacity - $available),
                'status' => StorageLocation::STATUS_ONLINE,
                'last_checked_at' => now(),
                'last_error' => null,
            ]);

            session()->flash(
                'storage-success',
                'Almacenamiento disponible.'
            );
        } catch (Throwable $exception) {
            $message = $exception instanceof \RuntimeException
                ? $exception->getMessage()
                : 'No se pudo comprobar el almacenamiento.';

            $location->update([
                'status' => StorageLocation::STATUS_ERROR,
                'last_checked_at' => now(),
                'last_error' => $message,
            ]);

            session()->flash('storage-error', $message);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        return view('livewire.settings.storage', [
            'locations' => StorageLocation::query()
                ->withCount('recordings')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),

            'statistics' => [
                'total' => StorageLocation::count(),

                'active' => StorageLocation::query()
                    ->active()
                    ->count(),

                'online' => StorageLocation::query()
                    ->active()
                    ->online()
                    ->count(),

                'remote' => StorageLocation::query()
                    ->remote()
                    ->count(),
            ],
        ]);
    }
}
