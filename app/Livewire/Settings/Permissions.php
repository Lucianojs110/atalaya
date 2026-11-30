<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class Permissions extends Component
{
    #[Locked]
    public ?int $roleId = null;

    public array $selectedPermissions = [];

    public const ROLE_LABELS = [
        'super_admin' => 'Administrador',
        'installer' => 'Instalador',
        'customer' => 'Cliente',
        'operator' => 'Operador',
        'viewer' => 'Visualizador',
    ];

    public const ROLE_DESCRIPTIONS = [
        'super_admin' => 'Acceso completo al sistema.',
        'installer' => 'Instalación y mantenimiento de equipos.',
        'customer' => 'Administración de sus instalaciones.',
        'operator' => 'Monitoreo y gestión de eventos.',
        'viewer' => 'Acceso de solo lectura.',
    ];

    public const PROTECTED_PERMISSIONS = [
        'users.view',
        'users.create',
        'users.update',
        'storage.view',
        'storage.manage',
        'settings.manage',
        'roles.manage',
    ];

    public const PERMISSION_GROUPS = [

        'Instalaciones' => [
            'sites.view' => 'Ver instalaciones',
            'sites.create' => 'Crear instalaciones',
            'sites.update' => 'Editar instalaciones',
        ],

        'Dispositivos' => [
            'devices.view' => 'Ver dispositivos',
            'devices.create' => 'Agregar dispositivos',
            'devices.update' => 'Editar dispositivos',
            'devices.check' => 'Comprobar dispositivos',
        ],

        'Cámaras' => [
            'cameras.view' => 'Ver cámaras en directo',
            'cameras.update' => 'Editar cámaras',
            'cameras.ptz' => 'Controlar cámaras PTZ',
            'cameras.snapshot' => 'Capturar imágenes',
        ],

        'Eventos' => [
            'events.view' => 'Ver eventos',
            'events.acknowledge' => 'Confirmar eventos',
            'events.manage' => 'Administrar eventos',
        ],

        'Grabaciones' => [
            'recordings.view' => 'Ver grabaciones',
            'recordings.download' => 'Descargar grabaciones',
            'recordings.create' => 'Solicitar grabaciones',
            'recordings.manage' => 'Administrar grabaciones',
        ],

        'Usuarios' => [
            'users.view' => 'Ver usuarios',
            'users.create' => 'Crear usuarios',
            'users.update' => 'Editar usuarios',
        ],

        'Almacenamiento' => [
            'storage.view' => 'Ver almacenamientos',
            'storage.manage' => 'Administrar almacenamientos',
        ],

        'Configuración' => [
            'settings.manage' => 'Administrar configuración',
            'roles.manage' => 'Administrar roles y permisos',
        ],

    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    public function mount(): void
    {
        $role = Role::query()
            ->where('guard_name', 'web')
            ->where('name', 'super_admin')
            ->first();

        if ($role) {
            $this->selectRole($role->id);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Catálogo
    |--------------------------------------------------------------------------
    */

    protected function catalog(): array
    {
        $permissions = [];

        foreach (self::PERMISSION_GROUPS as $group) {
            $permissions = array_merge(
                $permissions,
                array_keys($group)
            );
        }

        return $permissions;
    }

    /*
    |--------------------------------------------------------------------------
    | Inicializar permisos
    |--------------------------------------------------------------------------
    */

    public function initializePermissions(): void
    {
        DB::transaction(function () {

            foreach ($this->catalog() as $name) {
                Permission::findOrCreate($name, 'web');
            }

            $admin = Role::findByName('super_admin', 'web');

            $admin->givePermissionTo($this->catalog());
        });

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        if ($this->roleId) {
            $this->selectRole($this->roleId);
        }

        session()->flash(
            'permissions-success',
            'Catálogo de permisos inicializado correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Seleccionar rol
    |--------------------------------------------------------------------------
    */

    public function selectRole(int $id): void
    {
        $role = Role::query()
            ->where('guard_name', 'web')
            ->findOrFail($id);

        $this->roleId = $role->id;

        $this->selectedPermissions = $role->permissions()
            ->pluck('name')
            ->toArray();

        $this->resetValidation();
    }

    protected function editableRole(): Role
    {
        abort_if($this->roleId === null, 404);

        $role = Role::query()
            ->where('guard_name', 'web')
            ->findOrFail($this->roleId);

        abort_if($role->name === 'super_admin', 403);

        return $role;
    }

    /*
    |--------------------------------------------------------------------------
    | Selección de permisos
    |--------------------------------------------------------------------------
    */

    public function selectAll(): void
    {
        $this->editableRole();

        $this->selectedPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $this->catalog())
            ->whereNotIn('name', self::PROTECTED_PERMISSIONS)
            ->pluck('name')
            ->toArray();
    }

    public function clearAll(): void
    {
        $this->editableRole();

        $this->selectedPermissions = [];
    }

    public function toggleGroup(string $group): void
    {
        $this->editableRole();

        if (! array_key_exists($group, self::PERMISSION_GROUPS)) {
            return;
        }

        $names = array_diff(
            array_keys(self::PERMISSION_GROUPS[$group]),
            self::PROTECTED_PERMISSIONS
        );

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $names)
            ->pluck('name')
            ->toArray();

        $allSelected = empty(array_diff($permissions, $this->selectedPermissions));

        if ($allSelected) {
            $this->selectedPermissions = array_values(
                array_diff($this->selectedPermissions, $permissions)
            );
        } else {
            $this->selectedPermissions = array_values(
                array_unique(
                    array_merge($this->selectedPermissions, $permissions)
                )
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar permisos
    |--------------------------------------------------------------------------
    */

    public function save(): void
    {
        $role = $this->editableRole();

        $this->validate([
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['string'],
        ]);

        $allowed = array_diff(
            $this->catalog(),
            self::PROTECTED_PERMISSIONS
        );

        $selected = array_values(
            array_unique($this->selectedPermissions)
        );

        if (array_diff($selected, $allowed)) {
            $this->addError(
                'selectedPermissions',
                'Hay permisos que no pueden asignarse a este rol.'
            );

            return;
        }

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $selected)
            ->get();

        if ($permissions->count() !== count($selected)) {
            $this->addError(
                'selectedPermissions',
                'Uno o más permisos no están registrados.'
            );

            return;
        }

        // Conservar permisos externos al catálogo de esta pantalla.
        $externalPermissions = $role->permissions()
            ->whereNotIn('name', $this->catalog())
            ->get();

        DB::transaction(function () use (
            $role,
            $permissions,
            $externalPermissions
        ) {
            $role->syncPermissions(
                $permissions->merge($externalPermissions)
            );
        });

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        $this->selectedPermissions = $permissions
            ->pluck('name')
            ->toArray();

        session()->flash(
            'permissions-success',
            'Permisos actualizados correctamente.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->withCount(['permissions', 'users'])
            ->get()
            ->sortBy(
                fn($role) => array_search(
                    $role->name,
                    array_keys(self::ROLE_LABELS),
                    true
                ) === false
                    ? 999
                    : array_search(
                        $role->name,
                        array_keys(self::ROLE_LABELS),
                        true
                    )
            );

        $registeredPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->toArray();

        $selectedRole = $this->roleId
            ? $roles->firstWhere('id', $this->roleId)
            : null;

        $missingPermissions = array_diff(
            $this->catalog(),
            $registeredPermissions
        );

        return view('livewire.settings.permissions', [

            'roles' => $roles,
            'selectedRole' => $selectedRole,

            'roleLabels' => self::ROLE_LABELS,
            'roleDescriptions' => self::ROLE_DESCRIPTIONS,

            'permissionGroups' => self::PERMISSION_GROUPS,
            'protectedPermissions' => self::PROTECTED_PERMISSIONS,

            'registeredPermissions' => $registeredPermissions,
            'missingPermissions' => count($missingPermissions),

            'totalPermissions' => count($this->catalog()),

        ]);
    }
}
