<?php

namespace App\Livewire\Users;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('components.layouts.app')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';
    public string $filterRole = '';

    public bool $showModal = false;

    #[Locked]
    public ?int $userId = null;

    public string $name = '';
    public string $email = '';
    public string $role = 'viewer';

    public string $password = '';
    public string $password_confirmation = '';

    public const ROLE_LABELS = [
        'super_admin' => 'Administrador',
        'installer' => 'Instalador',
        'customer' => 'Cliente',
        'operator' => 'Operador',
        'viewer' => 'Visualizador',
    ];

    /*
    |--------------------------------------------------------------------------
    | Seguridad
    |--------------------------------------------------------------------------
    */

    public function boot(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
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

    public function updatedFilterRole(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'filterRole',
        ]);

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Validaciones
    |--------------------------------------------------------------------------
    */

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->ignore($this->userId),
            ],

            'role' => [
                'required',
                Rule::in(array_keys(self::ROLE_LABELS)),
                Rule::exists('roles', 'name')
                    ->where('guard_name', 'web'),
            ],

            'password' => [
                $this->userId ? 'nullable' : 'required',
                'confirmed',
                Password::min(8),
            ],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'role' => 'rol',
            'password' => 'contraseña',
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
            'userId',
            'name',
            'email',
            'role',
            'password',
            'password_confirmation',
        ]);

        $this->resetValidation();
    }

    public function create(): void
    {
        $this->resetForm();

        $this->showModal = true;
    }

    public function edit(int $userId): void
    {
        $user = User::with('roles')->findOrFail($userId);

        $this->resetForm();

        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;

        $this->role = $user->isSuperAdmin()
            ? 'super_admin'
            : ($user->roles->first()?->name ?? 'viewer');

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
        $this->email = strtolower(trim($this->email));

        $this->validate();

        $user = $this->userId
            ? User::findOrFail($this->userId)
            : new User();

        // Evitar que el administrador quite su propio rol.
        if (
            $user->exists
            && $user->id === auth()->id()
            && $this->role !== 'super_admin'
        ) {
            $this->addError(
                'role',
                'No podés modificar tu propio rol de administrador.'
            );

            return;
        }

        $isEditing = $user->exists;

        DB::transaction(function () use ($user) {

            $user->name = $this->name;

            if ($user->email !== $this->email) {
                $user->email_verified_at = null;
            }

            $user->email = $this->email;

            if ($this->password !== '') {
                $user->password = $this->password;
            }

            $user->save();

            $user->syncRoles([$this->role]);
        });

        $this->closeModal();

        session()->flash(
            'user-success',
            $isEditing
                ? 'Usuario actualizado correctamente.'
                : 'Usuario creado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas
    |--------------------------------------------------------------------------
    */

    protected function getStatistics(): array
    {
        return [
            'total' => User::count(),

            'admins' => User::role('super_admin')->count(),

            'installers' => User::role('installer')->count(),

            'customers' => User::role('customer')->count(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $query = User::query()
            ->with('roles')
            ->withCount([
                'ownedSites',
                'assignedSites' => fn($query) =>
                $query->where('site_user.is_active', true),
            ]);

        $search = trim($this->search);

        if ($search !== '') {

            $query->where(function (Builder $query) use ($search) {

                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($this->filterRole !== '') {
            $query->whereHas('roles', function ($query) {
                $query->where('name', $this->filterRole);
            });
        }

        return view('livewire.users.index', [

            'users' => $query
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(15),

            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->whereIn('name', array_keys(self::ROLE_LABELS))
                ->orderBy('name')
                ->get(),

            'roleLabels' => self::ROLE_LABELS,

            'statistics' => $this->getStatistics(),
        ]);
    }
}
