<?php

namespace App\Livewire\Settings;

use App\Jobs\Recordings\UploadRecordingJob;
use App\Models\Recording;
use App\Models\StorageLocation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage as Filesystem;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;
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

    /*
    |--------------------------------------------------------------------------
    | Autorización
    |--------------------------------------------------------------------------
    */

    public function boot(): void
    {
        abort_unless(
            auth()->user()?->isSuperAdmin(),
            403
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Discos configurados en Laravel
    |--------------------------------------------------------------------------
    */

    protected function usesConfiguredDisk(): bool
    {
        return filled($this->disk)
            && $this->driver === 's3'
            && config(
                "filesystems.disks.{$this->disk}.driver"
            ) === 's3';
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones
    |--------------------------------------------------------------------------
    */

    protected function rules(): array
    {
        $configuredDisk = $this->usesConfiguredDisk();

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

            'disk' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-zA-Z0-9_-]+$/',
            ],

            'rootPath' => [
                Rule::requiredIf(
                    $this->driver === 'local'
                        && config(
                            "filesystems.disks.{$this->disk}.driver"
                        ) !== 'local'
                ),
                'nullable',
                'string',
                'max:255',
            ],

            'bucket' => [
                Rule::requiredIf(
                    $this->driver === 's3'
                        && ! $configuredDisk
                ),
                'nullable',
                'string',
                'max:255',
            ],

            'region' => [
                Rule::requiredIf(
                    $this->driver === 's3'
                        && ! $configuredDisk
                ),
                'nullable',
                'string',
                'max:255',
            ],

            'endpoint' => [
                'nullable',
                'url:https',
                'max:255',
            ],

            'accessKey' => [
                'nullable',
                'string',
                'max:2048',
            ],

            'secretKey' => [
                'nullable',
                'string',
                'max:2048',
            ],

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

        $this->rootPath = $this->driver === 'local'
            ? storage_path('app/private')
            : '';

        $this->bucket = '';

        $this->region = 'auto';

        $this->endpoint = '';

        $this->accessKey = '';

        $this->secretKey = '';

        $this->loadConfiguredDisk();
    }

    public function updatedDisk(): void
    {
        $this->loadConfiguredDisk();
    }

    protected function loadConfiguredDisk(): void
    {
        if (! $this->usesConfiguredDisk()) {
            return;
        }

        $config = config(
            "filesystems.disks.{$this->disk}",
            []
        );

        $this->bucket = $config['bucket'] ?? '';

        $this->region = $config['region'] ?? 'auto';

        $this->endpoint = $config['endpoint'] ?? '';

        $this->rootPath = $config['root'] ?? '';

        $this->accessKey = '';

        $this->secretKey = '';
    }

    /*
    |--------------------------------------------------------------------------
    | Crear almacenamiento
    |--------------------------------------------------------------------------
    */

    public function create(): void
    {
        $this->resetForm();

        $this->rootPath = storage_path('app/private');

        $this->isDefault = ! StorageLocation::query()
            ->active()
            ->default()
            ->exists();

        $this->showModal = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Editar almacenamiento
    |--------------------------------------------------------------------------
    */

    public function edit(int $id): void
    {
        $location = StorageLocation::findOrFail($id);

        $this->resetForm();

        $this->storageId = $location->id;

        $this->name = $location->name;

        $this->driver = $location->driver;

        $this->disk = $location->disk
            ?? $location->driver;

        $this->rootPath = $location->root_path ?? '';

        $this->bucket = $location->bucket ?? '';

        $this->region = $location->region ?? 'auto';

        $this->endpoint = $location->endpoint ?? '';

        $this->isDefault = $location->is_default;

        $this->isActive = $location->is_active;

        /*
        |--------------------------------------------------------------------------
        | No enviar credenciales existentes al navegador
        |--------------------------------------------------------------------------
        */

        $this->accessKey = '';

        $this->secretKey = '';

        $this->loadConfiguredDisk();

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
    | Guardar almacenamiento
    |--------------------------------------------------------------------------
    */

    public function save(): void
    {
        $this->name = trim($this->name);

        $this->disk = trim($this->disk);

        $this->rootPath = trim($this->rootPath);

        $this->bucket = trim($this->bucket);

        $this->region = trim($this->region);

        $this->endpoint = trim($this->endpoint);

        $this->loadConfiguredDisk();

        $this->validate();

        $location = $this->storageId
            ? StorageLocation::findOrFail($this->storageId)
            : new StorageLocation();

        $isEditing = $location->exists;

        $configuredDisk = $this->usesConfiguredDisk();

        /*
        |--------------------------------------------------------------------------
        | Validar almacenamiento predeterminado
        |--------------------------------------------------------------------------
        */

        if ($this->isDefault && ! $this->isActive) {

            $this->addError(
                'isActive',
                'El almacenamiento predeterminado debe estar activo.'
            );

            return;
        }

        if (
            $location->exists
            && $location->is_default
            && (! $this->isDefault || ! $this->isActive)
        ) {

            $this->addError(
                'isDefault',
                'Primero establecé otro almacenamiento como predeterminado.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Validar credenciales S3 personalizadas
        |--------------------------------------------------------------------------
        */

        if ($this->driver === 's3' && ! $configuredDisk) {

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

                    'accessKey' => [
                        'required',
                        'string',
                        'max:2048',
                    ],

                    'secretKey' => [
                        'required',
                        'string',
                        'max:2048',
                    ],

                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Verificar referencias existentes
        |--------------------------------------------------------------------------
        */

        $hasReferences = $location->exists && (

            $location->recordings()->exists()

            || $location->recordingPolicies()->exists()

            || $location->recordingJobs()->exists()

        );

        /*
        |--------------------------------------------------------------------------
        | Preparar datos
        |--------------------------------------------------------------------------
        */

        $data = [

            'name' => $this->name,

            'driver' => $this->driver,

            'disk' => $this->disk,

            'root_path' => $this->rootPath ?: null,

            'bucket' => $this->driver === 's3'
                ? ($this->bucket ?: null)
                : null,

            'region' => $this->driver === 's3'
                ? ($this->region ?: 'auto')
                : null,

            'endpoint' => $this->driver === 's3'
                ? ($this->endpoint ?: null)
                : null,

            'is_default' => $this->isDefault,

            'is_active' => $this->isActive,

        ];

        /*
        |--------------------------------------------------------------------------
        | Discos administrados por Laravel
        |--------------------------------------------------------------------------
        */

        if ($configuredDisk) {

            $config = config(
                "filesystems.disks.{$this->disk}",
                []
            );

            $data['bucket'] = $config['bucket'] ?? null;

            $data['region'] = $config['region'] ?? 'auto';

            $data['endpoint'] = $config['endpoint'] ?? null;

            $data['root_path'] = $config['root'] ?? null;

            if (
                $location->exists
                && $location->disk === $this->disk
                && $location->driver === $this->driver
                && $hasReferences
            ) {

                /*
                |--------------------------------------------------------------------------
                | Conservar destino histórico
                |--------------------------------------------------------------------------
                */

                $data['bucket'] = $location->bucket;

                $data['region'] = $location->region;

                $data['endpoint'] = $location->endpoint;

                $data['root_path'] = $location->root_path;
            }
        }

        $location->fill($data);

        /*
        |--------------------------------------------------------------------------
        | Proteger grabaciones existentes
        |--------------------------------------------------------------------------
        */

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

        /*
        |--------------------------------------------------------------------------
        | Administrar credenciales
        |--------------------------------------------------------------------------
        */

        if ($this->driver === 'local') {

            $location->access_key = null;

            $location->secret_key = null;
        } elseif (! $configuredDisk) {

            if ($this->accessKey !== '') {

                $location->access_key = $this->accessKey;
            }

            if ($this->secretKey !== '') {

                $location->secret_key = $this->secretKey;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Reiniciar estado si cambia la conexión
        |--------------------------------------------------------------------------
        */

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

            $location->status =
                StorageLocation::STATUS_UNKNOWN;

            $location->last_checked_at = null;

            $location->last_error = null;

            $location->capacity_bytes = null;

            $location->used_bytes = 0;

            $location->available_bytes = null;
        }

        /*
        |--------------------------------------------------------------------------
        | Guardar
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use ($location) {

            if ($this->isDefault) {

                StorageLocation::query()
                    ->where('is_default', true)
                    ->update([
                        'is_default' => false,
                    ]);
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
    | Establecer almacenamiento predeterminado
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
                ->update([
                    'is_default' => false,
                ]);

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
    | Activar / desactivar almacenamiento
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
    | Resolver almacenamiento remoto
    |--------------------------------------------------------------------------
    */

    protected function resolveRemoteDisk(
        StorageLocation $location
    ): FilesystemAdapter {

        $disk = $location->disk;

        /*
        |--------------------------------------------------------------------------
        | Disco configurado en Laravel
        |--------------------------------------------------------------------------
        */

        if (
            filled($disk)
            && config(
                "filesystems.disks.{$disk}.driver"
            ) === 's3'
        ) {

            return Filesystem::disk($disk);
        }

        /*
        |--------------------------------------------------------------------------
        | Almacenamiento S3 personalizado
        |--------------------------------------------------------------------------
        */

        return Filesystem::build([

            'driver' => 's3',

            'key' => $location->access_key,

            'secret' => $location->secret_key,

            'region' => $location->region ?: 'auto',

            'bucket' => $location->bucket,

            'endpoint' => $location->endpoint,

            'root' => trim(
                $location->root_path ?? '',
                '/'
            ),

            'use_path_style_endpoint' => (bool) (
                $location->settings['use_path_style_endpoint']
                ?? false
            ),

            'throw' => true,

        ]);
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

        try {

            if ($location->isLocal()) {

                $this->checkLocalStorage($location);
            } elseif (
                $location->driver === StorageLocation::DRIVER_S3
            ) {

                $this->checkRemoteStorage($location);
            } else {

                throw new RuntimeException(
                    'Tipo de almacenamiento no compatible.'
                );
            }

            $location->update([

                'status' => StorageLocation::STATUS_ONLINE,

                'last_checked_at' => now(),

                'last_error' => null,

            ]);

            session()->flash(
                'storage-success',
                'Almacenamiento disponible.'
            );
        } catch (Throwable $exception) {

            report($exception);

            $message = 'No se pudo comprobar el almacenamiento.';

            $location->update([

                'status' => StorageLocation::STATUS_ERROR,

                'last_checked_at' => now(),

                'last_error' => $message,

            ]);

            session()->flash(
                'storage-error',
                $message
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar almacenamiento local
    |--------------------------------------------------------------------------
    */

    protected function checkLocalStorage(
        StorageLocation $location
    ): void {

        $path = $location->root_path
            ?: config(
                "filesystems.disks.{$location->disk}.root"
            );

        if (! $path || ! is_dir($path)) {

            throw new RuntimeException(
                'El directorio no existe.'
            );
        }

        if (
            ! is_readable($path)
            || ! is_writable($path)
        ) {

            throw new RuntimeException(
                'El directorio no tiene permisos de lectura y escritura.'
            );
        }

        $capacity = disk_total_space($path);

        $available = disk_free_space($path);

        if (
            $capacity === false
            || $available === false
        ) {

            throw new RuntimeException(
                'No se pudo consultar el espacio disponible.'
            );
        }

        $location->update([

            'capacity_bytes' => (int) $capacity,

            'available_bytes' => (int) $available,

            'used_bytes' => (int) (
                $capacity - $available
            ),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Comprobar almacenamiento remoto
    |--------------------------------------------------------------------------
    */

    protected function checkRemoteStorage(
        StorageLocation $location
    ): void {

        $disk = $this->resolveRemoteDisk($location);

        $testPath = 'health-check/'
            . Str::uuid()
            . '.txt';

        $content = 'Atalaya storage health check';

        $written = false;

        try {

            $written = $disk->put(
                $testPath,
                $content
            );

            if (! $written) {

                throw new RuntimeException(
                    'No se pudo escribir en el almacenamiento remoto.'
                );
            }

            if ($disk->get($testPath) !== $content) {

                throw new RuntimeException(
                    'No se pudo verificar la lectura remota.'
                );
            }
        } finally {

            if ($written) {

                if (! $disk->delete($testPath)) {

                    throw new RuntimeException(
                        'No se pudo eliminar el archivo de comprobación.'
                    );
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Espacio registrado por Atalaya
        |--------------------------------------------------------------------------
        |
        | R2 no tiene una capacidad fija equivalente
        | a la de un disco local.
        |
        */

        $usedBytes = $location->recordings()

            ->where(
                'status',
                Recording::STATUS_COMPLETED
            )

            ->where(
                'metadata->remote_available',
                true
            )

            ->sum('size_bytes');

        $location->update([

            'capacity_bytes' => null,

            'available_bytes' => null,

            'used_bytes' => (int) $usedBytes,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas de grabaciones
    |--------------------------------------------------------------------------
    */

    protected function recordingStatistics(): array
    {
        $query = Recording::query()

            ->where(
                'status',
                Recording::STATUS_COMPLETED
            );

        /*
        |--------------------------------------------------------------------------
        | Grabaciones locales
        |--------------------------------------------------------------------------
        */

        $localQuery = (clone $query)
            ->where(function ($query) {

                $query->where(
                    'metadata->local_available',
                    true
                )

                    ->orWhere(function ($query) {

                        $query->whereNull(
                            'metadata->local_available'
                        )

                            ->where(
                                'metadata->storage_disk',
                                config(
                                    'recordings.storage.temporary_disk',
                                    'local'
                                )
                            );
                    });
            });

        /*
        |--------------------------------------------------------------------------
        | Grabaciones remotas
        |--------------------------------------------------------------------------
        */

        $remoteQuery = (clone $query)
            ->where(function ($query) {

                $query->where(
                    'metadata->remote_available',
                    true
                )

                    ->orWhere(function ($query) {

                        $query->whereNull(
                            'metadata->remote_available'
                        )

                            ->where(
                                'metadata->upload_status',
                                'uploaded'
                            );
                    });
            });

        return [

            'total' => (clone $query)->count(),

            'total_bytes' => (int) (clone $query)
                ->sum('size_bytes'),

            'local_count' => (clone $localQuery)
                ->count(),

            'local_bytes' => (int) (clone $localQuery)
                ->sum('size_bytes'),

            'remote_count' => (clone $remoteQuery)
                ->count(),

            'remote_bytes' => (int) (clone $remoteQuery)
                ->sum('size_bytes'),

            'pending' => (clone $query)

                ->whereIn('metadata->upload_status', [

                    'waiting',

                    'pending',

                ])

                ->count(),

            'uploading' => (clone $query)

                ->where(
                    'metadata->upload_status',
                    'uploading'
                )

                ->count(),

            'uploaded' => (clone $query)

                ->where(
                    'metadata->upload_status',
                    'uploaded'
                )

                ->count(),

            'failed' => (clone $query)

                ->where(
                    'metadata->upload_status',
                    'failed'
                )

                ->count(),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Recuperar subidas pendientes
    |--------------------------------------------------------------------------
    */

    public function retryPendingUploads(): void
    {
        $remoteDisk = config(
            'recordings.storage.destination_disk',
            'r2'
        );

        $remoteStorage = StorageLocation::query()

            ->active()

            ->where(
                'driver',
                StorageLocation::DRIVER_S3
            )

            ->where('disk', $remoteDisk)

            ->first();

        if (! $remoteStorage) {

            session()->flash(
                'storage-error',
                'No hay un almacenamiento remoto activo configurado.'
            );

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Evitar ejecuciones simultáneas
        |--------------------------------------------------------------------------
        */

        $lock = Cache::lock(
            'storage-retry-pending-uploads',
            600
        );

        if (! $lock->get()) {

            session()->flash(
                'storage-error',
                'Ya se están recuperando las subidas pendientes.'
            );

            return;
        }

        $total = 0;

        $skipped = 0;

        try {

            $localDisk = Filesystem::disk(
                config(
                    'recordings.storage.temporary_disk',
                    'local'
                )
            );

            Recording::query()

                ->where(
                    'status',
                    Recording::STATUS_COMPLETED
                )

                ->where(function ($query) {

                    $query->whereIn(
                        'metadata->upload_status',
                        [
                            'waiting',
                            'pending',
                            'failed',
                        ]
                    )

                        ->orWhereNull(
                            'metadata->upload_status'
                        );
                })

                ->chunkById(
                    100,
                    function ($recordings) use (
                        &$total,
                        &$skipped,
                        $localDisk
                    ) {

                        foreach ($recordings as $recording) {

                            if ($recording->isExpired()) {

                                $skipped++;

                                continue;
                            }

                            if (
                                blank($recording->file_path)
                                || ! $localDisk->exists(
                                    $recording->file_path
                                )
                            ) {

                                $skipped++;

                                continue;
                            }

                            if (
                                $recording->metadata['remote_available']
                                ?? false
                            ) {

                                $skipped++;

                                continue;
                            }

                            /*
                            |--------------------------------------------------------------------------
                            | Limitar despachos repetidos
                            |--------------------------------------------------------------------------
                            */

                            $dispatchKey =
                                'storage-upload-dispatched:'
                                . $recording->id;

                            if (! Cache::add(
                                $dispatchKey,
                                true,
                                now()->addMinutes(5)
                            )) {

                                $skipped++;

                                continue;
                            }

                            try {

                                UploadRecordingJob::dispatch(
                                    $recording->id
                                );

                                $total++;
                            } catch (Throwable $exception) {

                                Cache::forget($dispatchKey);

                                report($exception);

                                $skipped++;
                            }
                        }
                    }
                );

            session()->flash(

                'storage-success',

                "{$total} grabaciones enviadas a la cola de subidas. "
                    . "{$skipped} omitidas."

            );
        } catch (Throwable $exception) {

            report($exception);

            session()->flash(
                'storage-error',
                "No se pudo completar la recuperación. "
                    . "{$total} grabaciones fueron encoladas."
            );
        } finally {

            $lock->release();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Información efectiva de almacenamiento
    |--------------------------------------------------------------------------
    */

    protected function storageDetails(
        StorageLocation $location
    ): array {

        $disk = $location->disk;

        $configured = filled($disk)

            && config(
                "filesystems.disks.{$disk}.driver"
            ) === $location->driver;

        $config = $configured
            ? config(
                "filesystems.disks.{$disk}",
                []
            )
            : [];

        return [

            'configured' => $configured,

            'disk' => $disk,

            'bucket' => $configured
                ? ($config['bucket'] ?? $location->bucket)
                : $location->bucket,

            'region' => $configured
                ? ($config['region'] ?? $location->region)
                : $location->region,

            'endpoint' => $configured
                ? ($config['endpoint'] ?? $location->endpoint)
                : $location->endpoint,

            'root_path' => $location->isLocal()
                ? (
                    $location->root_path
                    ?: ($config['root'] ?? null)
                )
                : (
                    $configured
                    ? ($config['root'] ?? null)
                    : $location->root_path
                ),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $locations = StorageLocation::query()

            ->withCount([
                'recordings' => function ($query) {
                    $query->where(
                        'status',
                        Recording::STATUS_COMPLETED
                    );
                },
            ])

            ->withSum([

                'recordings as recording_bytes' =>
                function ($query) {

                    $query->where(

                        'status',

                        Recording::STATUS_COMPLETED

                    );
                },

            ], 'size_bytes')

            ->orderByDesc('is_default')

            ->orderBy('name')

            ->get();

        $storageDetails = $locations

            ->mapWithKeys(function ($location) {

                return [

                    $location->id =>
                    $this->storageDetails($location),

                ];
            })

            ->toArray();

        return view('livewire.settings.storage', [

            'locations' => $locations,

            'storageDetails' => $storageDetails,

            'statistics' => [

                'total' => $locations->count(),

                'active' => $locations

                    ->where('is_active', true)

                    ->count(),

                'online' => $locations

                    ->where('is_active', true)

                    ->where(

                        'status',

                        StorageLocation::STATUS_ONLINE

                    )

                    ->count(),

                'remote' => $locations

                    ->where(

                        'driver',

                        StorageLocation::DRIVER_S3

                    )

                    ->count(),

            ],

            'recordingStatistics' =>
            $this->recordingStatistics(),

        ]);
    }
}
