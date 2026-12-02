<?php

namespace App\Livewire\Sites;

use App\Models\Site;
use App\Models\User;
use App\Jobs\P2p\DeleteSiteJob;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class Index extends Component
{
    use WithPagination, AuthorizesRequests;

    public string $search = '';
    public string $status = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $siteId = null;

    public $owner_id = null;

    public string $name = '';
    public string $description = '';
    public string $address = '';
    public string $city = '';
    public string $province = '';
    public string $country = 'AR';
    public string $postal_code = '';
    public string $timezone = 'America/Argentina/Buenos_Aires';

    public bool $is_active = true;

    /*
    |--------------------------------------------------------------------------
    | Eliminación
    |--------------------------------------------------------------------------
    */

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deleteSiteId = null;

    public string $deleteSiteName = '';

    public int $deleteDevicesCount = 0;

    public int $deleteCamerasCount = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Site::class);
    }

    protected function rules(): array
    {
        return [
            'owner_id' => ['required', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'country' => ['required', 'string', 'in:AR,UY'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'timezone' => ['required', 'timezone'],
            'is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'owner_id.required' => 'Seleccioná un propietario.',
            'owner_id.exists' => 'El propietario seleccionado no existe.',
            'name.required' => 'Ingresá el nombre de la instalación.',
            'country.required' => 'Ingresá el país.',
            'timezone.required' => 'Seleccioná una zona horaria.',
            'timezone.timezone' => 'La zona horaria no es válida.',
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', Site::class);

        $this->resetForm();

        $this->owner_id = auth()->id();

        $this->showModal = true;
    }

    public function edit(int $id): void
    {
        $site = Site::findOrFail($id);

        $this->authorize('update', $site);

        $this->resetForm();

        $this->siteId = $site->id;
        $this->owner_id = $site->owner_id;
        $this->name = $site->name;
        $this->description = $site->description ?? '';
        $this->address = $site->address ?? '';
        $this->city = $site->city ?? '';
        $this->province = $site->province ?? '';
        $this->country = $site->country ?? 'AR';
        $this->postal_code = $site->postal_code ?? '';
        $this->timezone = $site->timezone;
        $this->is_active = $site->is_active;

        $this->showModal = true;
    }

    public function save(): void
    {
        $site = null;

        if ($this->siteId) {

            $site = Site::findOrFail($this->siteId);

            $this->authorize('update', $site);
        } else {

            $this->authorize('create', Site::class);
        }

        $data = $this->validate();

        if ($site) {

            $site->update($data);

            session()->flash(
                'success',
                'Instalación actualizada correctamente.'
            );
        } else {

            $data['created_by'] = auth()->id();

            Site::create($data);

            session()->flash(
                'success',
                'Instalación creada correctamente.'
            );
        }

        $this->closeModal();
        $this->resetPage();
    }

    public function closeModal(): void
    {
        $this->showModal = false;

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset([
            'siteId',
            'owner_id',
            'name',
            'description',
            'address',
            'city',
            'province',
            'country',
            'postal_code',
            'timezone',
            'is_active',
        ]);

        $this->resetValidation();
    }

    /*
    |--------------------------------------------------------------------------
    | Confirmar eliminación
    |--------------------------------------------------------------------------
    */

    public function confirmDelete(int $id): void
    {
        abort_unless(
            auth()->user()->isSuperAdmin(),
            403
        );

        $site = Site::query()
            ->accessibleBy(auth()->user())
            ->withCount([
                'devices',
                'cameras',
            ])
            ->findOrFail($id);

        $this->deleteSiteId = $site->id;
        $this->deleteSiteName = $site->name;
        $this->deleteDevicesCount = $site->devices_count;
        $this->deleteCamerasCount = $site->cameras_count;

        $this->showDeleteModal = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cancelar eliminación
    |--------------------------------------------------------------------------
    */

    public function cancelDelete(): void
    {
        $this->reset([
            'showDeleteModal',
            'deleteSiteId',
            'deleteSiteName',
            'deleteDevicesCount',
            'deleteCamerasCount',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar instalación
    |--------------------------------------------------------------------------
    */

    public function deleteSite(): void
    {
        abort_unless(
            auth()->user()->isSuperAdmin(),
            403
        );

        if (! $this->showDeleteModal || ! $this->deleteSiteId) {
            return;
        }

        $site = Site::query()
            ->accessibleBy(auth()->user())
            ->findOrFail($this->deleteSiteId);

        try {

            DeleteSiteJob::dispatch($site->id);
        } catch (Throwable $exception) {

            report($exception);

            $this->cancelDelete();

            session()->flash(
                'error',
                'No se pudo solicitar la eliminación de la instalación.'
            );

            return;
        }

        $this->cancelDelete();

        $this->resetPage();

        session()->flash(
            'success',
            'Eliminación de la instalación solicitada.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $user = auth()->user();

        $this->authorize('viewAny', Site::class);

        $baseQuery = Site::query()
            ->accessibleBy($user);

        if (! $user->isSuperAdmin()) {
            $baseQuery->active();
        }

        $totalSites = (clone $baseQuery)->count();

        $activeSites = (clone $baseQuery)
            ->active()
            ->count();

        $totalCameras = \App\Models\Camera::query()
            ->accessibleBy($user)
            ->count();

        $sites = (clone $baseQuery)
            ->with('owner')
            ->withCount([
                'devices',
                'cameras',
            ])
            ->when(
                filled($this->search),
                fn($query) => $query->search($this->search)
            )
            ->when(
                $this->status !== '',
                fn($query) => $query->where(
                    'is_active',
                    $this->status === 'active'
                )
            )
            ->latest('id')
            ->paginate(15);

        $owners = $user->isSuperAdmin() && $this->showModal
            ? User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            : collect();

        return view('livewire.sites.index', [
            'sites' => $sites,
            'owners' => $owners,
            'totalSites' => $totalSites,
            'activeSites' => $activeSites,
            'totalCameras' => $totalCameras,
        ])->layout('components.layouts.app');
    }
}
