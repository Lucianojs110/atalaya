<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function ownedSites(): HasMany
    {
        return $this->hasMany(Site::class, 'owner_id');
    }

    public function createdSites(): HasMany
    {
        return $this->hasMany(Site::class, 'created_by');
    }

    public function assignedSites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class, 'site_user')
            ->withPivot([
                'assigned_by',
                'is_active',
            ])
            ->withTimestamps();
    }

    public function requestedRecordingJobs(): HasMany
    {
        return $this->hasMany(
            RecordingJob::class,
            'requested_by'
        );
    }

    public function acknowledgedEvents(): HasMany
    {
        return $this->hasMany(
            DeviceEvent::class,
            'acknowledged_by'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Instalaciones accesibles
    |--------------------------------------------------------------------------
    */

    public function accessibleSites(): Builder
    {
        return Site::query()->accessibleBy($this);
    }

    public function canAccessSite(Site $site): bool
    {
        return $site->canBeAccessedBy($this);
    }

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    */

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isInstaller(): bool
    {
        return $this->hasRole('installer');
    }

    public function isCustomer(): bool
    {
        return $this->hasRole('customer');
    }

    public function isOperator(): bool
    {
        return $this->hasRole('operator');
    }

    public function isViewer(): bool
    {
        return $this->hasRole('viewer');
    }
}
